<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\Port\SyncRequests;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Domain\Model\SyncRun;
use Cadence\RaceCatalog\Domain\Port\SyncRunRepository;
use Cadence\RaceCatalog\Infrastructure\Geo\GeoplateformeGeocoder;
use Cadence\Shared\Clock\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fakes\FixedClock;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, FixedClock::at('2026-12-27T10:00:00+00:00'));
    $this->raceId = app(RecordListingUseCase::class)->execute(new RecordListingInput(
        'KLIKEGO', '1475354249825', 'Trail de la Vilaine', 'Muzillac', '56', 47.5536, -2.4806, '2027-02-21', null,
        'https://www.klikego.com/inscription/vilaine', 'OPEN', [new RaceEventInput('28 km', 28000, 640, 'TRAIL', '09:00', 2400)],
    ))->raceId;
});

describe('Feature: Trailfinder screens', function (): void {
    it('asks for a place before searching', function (): void {
        $this->get('/races')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Races/Search')->where('origin', null)->where('races', []));
    });

    it('lists the races around the chosen place, in the shape the screen expects', function (): void {
        $this->get('/races?lat=47.5531&lon=-2.5567&radius=20&place=Ambon')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Races/Search')
                ->where('criteria.originLabel', 'Ambon')
                ->where('criteria.radiusKm', 20)
                ->has('races', 1)
                ->where('races.0.editionId', $this->raceId.'/2027-02-21')
                ->where('races.0.registration', 'OPEN')
                ->where('races.0.events.0.priceEuros', 24)
                ->where('races.0.targeted', false));
    });

    it('rejects a nonsense radius', function (): void {
        $this->get('/races?lat=47.5&lon=-2.5&radius=999')->assertSessionHasErrors('radius');
    });

    it('marks a race the athlete already targets and links its program', function (): void {
        DB::table('training_programs')->insert([
            'id' => 'prog-1', 'tenant_id' => 'tenant-thomas', 'name' => 'Prépa Vilaine', 'goal' => '', 'target_race_name' => 'Trail de la Vilaine', 'target_race_date' => '2027-02-21',
            'start_date' => '2026-12-28', 'priority' => 'A', 'status' => 'ACTIVE', 'objectives' => '[]', 'assigned_activity_ids' => '[]', 'version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get("/races/{$this->raceId}/2027-02-21")
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Races/Show')
                ->where('race.name', 'Trail de la Vilaine')
                ->where('race.targeted', true)
                ->where('race.programId', 'prog-1')
                ->where('race.events.0.startTime', '09:00')
                ->where('race.sources.0.name', 'Klikego'));
    });

    it('answers 404 for an unknown race or edition', function (): void {
        $this->get("/races/{$this->raceId}/2030-01-01")->assertNotFound();
        $this->get('/races/nope/2027-02-21')->assertNotFound();
    });

    it('suggests places for "Autour de"', function (): void {
        Http::fake([GeoplateformeGeocoder::ENDPOINT.'*' => Http::response(['features' => [
            ['geometry' => ['coordinates' => [-2.5567, 47.5531]], 'properties' => ['label' => 'Ambon']],
        ]])]);

        $this->getJson('/races/places?q=Ambo')->assertOk()->assertExactJson(['places' => [['label' => 'Ambon', 'latitude' => 47.5531, 'longitude' => -2.5567]]]);
    });

    it('shows the sources, and lets only the catalogue admins ask for a sync', function (): void {
        $this->get('/races/sources')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Races/Sources')
            ->has('sources', 5)->where('stats.races', 1)->where('canSync', false)->where('syncing', false));
        $this->post('/races/sync')->assertForbidden();

        config(['cadence.trailfinder.admins' => ['test@example.test']]);
        $this->post('/races/sync')->assertRedirect();
        expect(app(SyncRequests::class)->isPending())->toBeTrue();
    });

    it('flags a source that stopped feeding the catalogue, on the sources screen and for admins on the search', function (): void {
        $run = static fn (string $id, string $source, string $status, string $at, int $read, ?string $error = null) => app(SyncRunRepository::class)->save(SyncRun::fromSnapshot([
            'id' => $id, 'source' => $source, 'trigger' => 'NIGHTLY', 'status' => $status, 'started_at' => "{$at}T03:00:00+00:00", 'finished_at' => "{$at}T03:05:00+00:00",
            'read' => $read, 'discovered' => 0, 'editions_added' => 0, 'revised' => 0, 'unchanged' => $read, 'rejected' => 0, 'rejections' => [], 'error' => $error,
        ]));
        foreach (['DATATOURISME', 'PROTIMING', 'ADEORUN', 'FINISHERS'] as $source) {
            $run("{$source}-1", $source, 'SUCCEEDED', '2026-12-27', 80);
        }
        $run('k-1', 'KLIKEGO', 'FAILED', '2026-12-27', 0, 'HTTP 403');
        $run('k-2', 'KLIKEGO', 'SUCCEEDED', '2026-12-25', 120);

        $this->get('/races/sources')->assertInertia(fn (Assert $p) => $p
            ->where('sources', fn ($sources) => collect($sources)->firstWhere('key', 'KLIKEGO')['health'] === 'FAILING'
                && collect($sources)->firstWhere('key', 'KLIKEGO')['problems'] === ['La dernière passe a échoué : HTTP 403', 'Pas de passe réussie depuis 55 h.']
                && collect($sources)->firstWhere('key', 'PROTIMING')['health'] === 'OK'));
        $this->get('/races')->assertInertia(fn (Assert $p) => $p->where('syncTroubles', []));

        config(['cadence.trailfinder.admins' => ['test@example.test']]);
        $this->get('/races')->assertInertia(fn (Assert $p) => $p->where('syncTroubles', [['name' => 'Klikego', 'level' => 'FAILING', 'problem' => 'La dernière passe a échoué : HTTP 403']]));
    });

    it('runs a requested sync on the next scheduler tick, once', function (): void {
        config(['cadence.trailfinder.pause_ms' => 0]);
        Http::fake(['*' => Http::response('')]);
        app(SyncRequests::class)->request();

        $this->artisan('races:sync', ['--if-requested' => true, '--zone' => ['bre']]);
        $this->artisan('races:sync', ['--if-requested' => true, '--zone' => ['bre']]);

        expect(DB::table('race_sync_runs')->where('trigger', 'MANUAL')->count())->toBe(5) // one per source, one pass
            ->and(app(SyncRequests::class)->isPending())->toBeFalse();
    });
});
