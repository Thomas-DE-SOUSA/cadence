<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\Shared\Clock\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fakes\FixedClock;

uses(RefreshDatabase::class);

function listVilaine(string $status): string
{
    return app(RecordListingUseCase::class)->execute(new RecordListingInput(
        'KLIKEGO', 'k-1', 'Trail de la Vilaine', 'Muzillac', '56', 47.5536, -2.4806, '2027-02-21', null, null, $status,
        [new RaceEventInput('28 km', 28000, 640, 'TRAIL', null, null)],
    ))->raceId;
}

beforeEach(function (): void {
    $this->clock = FixedClock::at('2026-12-27T10:00:00+00:00');
    $this->app->instance(Clock::class, $this->clock);
    $this->raceId = listVilaine('NOT_YET_OPEN');
});

describe('Feature: Following a race', function (): void {
    it('follows from the race page, then alerts on the search page when registration opens', function (): void {
        $this->post("/races/{$this->raceId}/2027-02-21/follow")->assertRedirect()->assertSessionHas('status');
        $this->get("/races/{$this->raceId}/2027-02-21")->assertInertia(fn (Assert $p) => $p->where('race.followed', true));

        listVilaine('OPEN'); // the next sync sees registration open
        $this->artisan('races:watch')->assertSuccessful();

        $this->get('/races')->assertInertia(fn (Assert $p) => $p
            ->where('raceAlerts', 1)
            ->has('alerts', 1)
            ->where('alerts.0.kind', 'REGISTRATION_OPENED')
            ->where('alerts.0.raceName', 'Trail de la Vilaine')
            ->where('alerts.0.date', '2027-02-21'));

        $id = DB::table('race_alerts')->value('id');
        $this->post("/races/alerts/{$id}/read")->assertRedirect();
        $this->get('/races')->assertInertia(fn (Assert $p) => $p->where('raceAlerts', 0)->has('alerts', 0));
    });

    it('stops alerting once unfollowed, and keeps alerts to their athlete', function (): void {
        $this->post("/races/{$this->raceId}/2027-02-21/follow");
        $this->delete("/races/{$this->raceId}/2027-02-21/follow")->assertSessionHas('status', 'Tu ne suis plus cette course.');
        listVilaine('OPEN');
        $this->artisan('races:watch');
        expect(DB::table('race_alerts')->count())->toBe(0);

        $this->post("/races/{$this->raceId}/2027-02-21/follow");
        DB::table('race_follows')->update(['last_status' => 'NOT_YET_OPEN']);
        $this->artisan('races:watch');
        DB::table('race_alerts')->update(['tenant_id' => 'tenant-someone-else']);
        $this->get('/races')->assertInertia(fn (Assert $p) => $p->where('raceAlerts', 0)->has('alerts', 0));
        $this->post('/races/alerts/'.DB::table('race_alerts')->value('id').'/read');
        expect(DB::table('race_alerts')->whereNull('read_at')->count())->toBe(1);
    });

    it('refuses an edition that does not exist, and drops a follow once the race is over', function (): void {
        $this->post("/races/{$this->raceId}/2027-03-01/follow")->assertSessionHasErrors('follow');

        $this->post("/races/{$this->raceId}/2027-02-21/follow");
        $this->app->instance(Clock::class, FixedClock::at('2027-02-22T10:00:00+00:00'));
        $this->artisan('races:watch');

        expect(DB::table('race_follows')->count())->toBe(0);
    });
});
