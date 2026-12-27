<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\Port\ExtractedRace;
use Cadence\RaceCatalog\Application\Port\RaceExtractor;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Infrastructure\Geo\GeoplateformeGeocoder;
use Cadence\RaceCatalog\Infrastructure\Source\Finishers\FinishersDiscoverySource;
use Cadence\Shared\Clock\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fakes\FixedClock;
use Tests\Support\Fakes\StubRaceExtractor;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, FixedClock::at('2026-12-28T03:30:00+00:00'));
    config(['cadence.trailfinder.pause_ms' => 0, 'cadence.trailfinder.discoveries_per_night' => 500]);
    $this->app->instance(RaceExtractor::class, new StubRaceExtractor(new ExtractedRace('St Valentin Forever Run', '2027-02-13', 'Saint-Germain-en-Laye', '78', 'https://foreverrun.fr', null, [
        ['name' => 'Passionnément', 'distanceMeters' => 26000, 'elevationGainMeters' => 115, 'kind' => 'TRAIL', 'priceCents' => 4900],
    ], 'HIGH')));
    $fixture = fn (string $name): string => (string) file_get_contents(__DIR__."/../../Fixtures/race-sources/finishers-{$name}.html");
    $base = FinishersDiscoverySource::BASE;
    Http::fake([
        "{$base}/ou-courir/europe/france/ile-de-france" => fn () => Http::response($fixture('region')),
        "{$base}/ou-courir/europe/france/ile-de-france/yvelines" => fn () => Http::response($fixture('department')),
        "{$base}/course/saint-valentin-forever-run" => fn () => Http::response($fixture('event')),
        "{$base}/*" => fn () => Http::response('<html></html>'),
        'https://foreverrun.fr/robots.txt' => Http::response("User-agent: *\nAllow: /"),
        'https://foreverrun.fr*' => Http::response('<html><head><title>St Valentin Forever Run</title></head><body><p>'.str_repeat('St Valentin Forever Run, 13 février 2027, Saint-Germain-en-Laye : 26 km. ', 4).'</p></body></html>'),
        GeoplateformeGeocoder::ENDPOINT.'*' => Http::response(['features' => [['geometry' => ['coordinates' => [2.0961, 48.8979]], 'properties' => ['context' => '78, Yvelines, Île-de-France']]]]),
    ]);
});

describe('Feature: Discovering races through an aggregator, read on their official site', function (): void {
    it('adds a race missing from the catalogue from its official site, and lists the unreadable ones', function (): void {
        $this->artisan('races:sync', ['--source' => 'FINISHERS', '--zone' => ['idf']])->assertSuccessful();

        $race = DB::table('races')->where('name', 'St Valentin Forever Run')->first();
        expect($race)->not->toBeNull()
            ->and(DB::table('race_source_refs')->where('race_id', $race->id)->value('source'))->toBe('LINK')
            ->and(DB::table('race_discoveries')->where('id', '/course/saint-valentin-forever-run')->value('status'))->toBe('ADDED')
            ->and(DB::table('race_discoveries')->where('status', 'NO_WEBSITE')->count())->toBeGreaterThan(10);

        config(['cadence.trailfinder.admins' => ['test@example.test']]);
        $this->get('/races/sources')->assertInertia(fn (Assert $p) => $p
            ->where('toAddByHand.0.reason', 'Pas de site officiel connu.')
            ->where('sources', fn ($s) => collect($s)->firstWhere('key', 'FINISHERS')['name'] === 'Finishers (découverte)'));
    });

    it('skips a race the catalogue already has under another name', function (): void {
        app(RecordListingUseCase::class)->execute(new RecordListingInput(
            'ADEORUN', 'a-1', 'Forever Run de la Saint-Valentin', 'Saint-Germain-en-Laye', '78', 48.8979, 2.0961, '2027-02-13', null, null, 'OPEN',
            [new RaceEventInput('26 km', 26000, null, 'TRAIL', null, null)],
        ));

        $this->artisan('races:sync', ['--source' => 'FINISHERS', '--zone' => ['idf']]);

        expect(DB::table('races')->count())->toBe(1)
            ->and(DB::table('race_discoveries')->where('id', '/course/saint-valentin-forever-run')->exists())->toBeFalse();
    });

    it('does not look the same races up again the next night', function (): void {
        $this->artisan('races:sync', ['--source' => 'FINISHERS', '--zone' => ['idf']]);
        Http::fake(); // reset the record of requests
        $sent = 0;
        Http::fake([
            '*' => function (HttpRequest $r) use (&$sent) {
                if (str_contains($r->url(), '/course/')) {
                    ++$sent;
                }

                return Http::response('<html></html>');
            },
        ]);

        $this->artisan('races:sync', ['--source' => 'FINISHERS', '--zone' => ['idf']]);

        expect($sent)->toBe(0);
    });
});
