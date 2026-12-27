<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Infrastructure\Geo\GeoplateformeGeocoder;
use Cadence\RaceCatalog\Infrastructure\Source\DataTourisme\DataTourismeSource;
use Cadence\RaceCatalog\Infrastructure\Source\Klikego\KlikegoSource;
use Cadence\RaceCatalog\Infrastructure\Source\Adeorun\AdeorunSource;
use Cadence\RaceCatalog\Infrastructure\Source\Finishers\FinishersDiscoverySource;
use Cadence\RaceCatalog\Infrastructure\Source\Protiming\ProtimingSource;
use Cadence\Shared\Clock\Clock;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\Fakes\FixedClock;

uses(RefreshDatabase::class);

const BRE_CSV_URL = 'https://static.data.gouv.fr/resources/x/datatourisme-reg-bre.csv';

function dataTourismeCsv(): string
{
    $rows = [
        ['Nom_du_POI', 'Categories_de_POI', 'Latitude', 'Longitude', 'Adresse_postale', 'Code_postal_et_commune', 'Periodes_regroupees', 'Covid19_mesures_specifiques', 'Createur_de_la_donnee', 'SIT_diffuseur', 'Date_de_mise_a_jour', 'Contacts_du_POI', 'Classements_du_POI', 'Description', 'URI_ID_du_POI'],
        ['Trail du Kreiz Breizh - TKB', 'core#SportsEvent|http://schema.org/Event', '48.0912', '-2.9897', '', '56930#Pluméliau-Bieuzy', '2027-03-27<->2027-03-27', '', 'OT', 'SIT Bretagne', '2026-12-01', '#https://tkb.example/', '', 'Parcours de 15 km et 30 km, avec "du dénivelé".', 'https://data.datatourisme.fr/38/tkb'],
        ['Fest-noz de la Saint-Patrick', 'http://schema.org/Event', '47.6', '-2.7', '', '56000#Vannes', '2027-03-17<->2027-03-17', '', 'OT', 'SIT', '', '', '', '', 'https://data.datatourisme.fr/38/fest'],
        ['Camping des Pins', 'core#Accommodation', '47.6', '-2.7', '', '56000#Vannes', '', '', 'OT', 'SIT', '', '', '', '', 'https://data.datatourisme.fr/38/camp'],
    ];
    $h = fopen('php://temp', 'r+');
    foreach ($rows as $r) {
        fputcsv($h, $r, escape: '');
    }
    rewind($h);

    return (string) stream_get_contents($h);
}

beforeEach(function (): void {
    $this->app->instance(Clock::class, FixedClock::at('2026-12-27T03:30:00+00:00'));
    Http::preventStrayRequests();
    Http::fake([
        DataTourismeSource::DATASET_API => Http::response(['resources' => [
            ['title' => 'datatourisme-reg-bre.csv', 'url' => BRE_CSV_URL],
            ['title' => 'datatourisme-reg-idf.csv', 'url' => 'https://static.data.gouv.fr/resources/x/datatourisme-reg-idf.csv'],
        ]]),
        // A fresh response per call: a stubbed body stream is consumed once.
        BRE_CSV_URL => fn () => Http::response(dataTourismeCsv()),
        KlikegoSource::SEARCH.'*' => fn () => Http::response(''),
        ProtimingSource::BASE.'/*' => fn () => Http::response(''),
        AdeorunSource::CALENDAR.'/*' => fn () => Http::response(''),
        FinishersDiscoverySource::BASE.'/*' => fn () => Http::response(''),
    ]);
    config(['cadence.trailfinder.pause_ms' => 0]);
});

describe('Feature: The nightly race sync', function (): void {
    it('imports the running races of the zone from DATAtourisme and logs the run', function (): void {
        $this->artisan('races:sync', ['--zone' => ['bre']])->assertSuccessful();

        expect(DB::table('races')->pluck('name')->all())->toBe(['Trail du Kreiz Breizh - TKB'])
            ->and(DB::table('race_sync_runs')->orderBy('source')->pluck('source')->all())->toBe(['ADEORUN', 'DATATOURISME', 'FINISHERS', 'KLIKEGO', 'PROTIMING'])
            ->and(json_decode((string) DB::table('races')->value('editions'), true)[0]['events'])->toHaveCount(2)
            ->and((array) DB::table('race_sync_runs')->where('source', 'DATATOURISME')->first())->toMatchArray(['source' => 'DATATOURISME', 'trigger' => 'NIGHTLY', 'status' => 'SUCCEEDED', 'read' => 1, 'discovered' => 1]);
    });

    it('is idempotent: a second pass changes nothing', function (): void {
        $this->artisan('races:sync', ['--zone' => ['bre']]);
        $this->artisan('races:sync', ['--zone' => ['bre'], '--manual' => true])->assertSuccessful();

        expect(DB::table('races')->count())->toBe(1)
            ->and((array) DB::table('race_sync_runs')->where('trigger', 'MANUAL')->where('source', 'DATATOURISME')->first())->toMatchArray(['unchanged' => 1, 'discovered' => 0]);
    });

    it('reads Klikego and Protiming, positions their towns, and merges them into the catalogue', function (): void {
        $page = fn (string $f) => (string) file_get_contents(base_path('tests/Fixtures/race-sources/'.$f));
        Http::swap(new Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake([
            DataTourismeSource::DATASET_API => Http::response(['resources' => []]),
            KlikegoSource::SEARCH.'*' => fn () => Http::response($page('klikego-search.html')),
            'https://www.klikego.com/inscription/*' => fn () => Http::response($page('klikego-event.html')),
            ProtimingSource::BASE.'/events?type=running&page=1' => fn () => Http::response($page('protiming-list.html')),
            ProtimingSource::BASE.'/events?*' => fn () => Http::response(''),
            ProtimingSource::BASE.'/events/*' => fn () => Http::response($page('protiming-event.html')),
            GeoplateformeGeocoder::ENDPOINT.'*' => fn ($request) => Http::response(['features' => [[
                'geometry' => ['coordinates' => [-2.5, 48.0]],
                'properties' => ['context' => (string) ($request->data()['q'] === 'Massy' ? '91' : ($request->data()['q'] === 'Houilles' ? '78' : '29')).', X, Y'],
            ]]]),
        ]);

        $this->artisan('races:sync', ['--zone' => ['bre', 'idf'], '--source' => 'klikego'])->assertSuccessful();
        $this->artisan('races:sync', ['--zone' => ['bre', 'idf'], '--source' => 'protiming'])->assertSuccessful();

        $names = DB::table('races')->orderBy('name')->pluck('name')->all();
        expect($names)->toContain('La Corrida de Quimper - 29ème édition', 'La Course des Résolutions', 'Corrida de Houilles')
            ->not->toContain('Marche Nordique du Léon Trégor Athlétisme', 'Tous en Mouvement', 'HUOT Corrida de Saint-Mihiel');
        $massy = DB::table('races')->where('name', 'La Course des Résolutions')->first();
        $edition = json_decode((string) $massy->editions, true)[0];
        expect($edition['registration_status'])->toBe('OPEN')
            ->and($edition['registration_url'])->toBe('https://www.protiming.fr/events/8688-la-course-des-resolutions')
            ->and($edition['events'][0])->toMatchArray(['distance_meters' => 10000, 'price_cents' => 2000]);
        // Klikego event pages are read for the D+; its /documents/ (GPX) never is.
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://www.klikego.com/inscription/'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'klikego.com/documents'));
    });

    it('is scheduled every night, and checks every minute for a sync asked from the app', function (): void {
        $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains((string) $e->command, 'races:sync'))->values();

        expect($events)->toHaveCount(2)
            ->and($events[0]->expression)->toBe('30 3 * * *')
            ->and((string) $events[1]->command)->toContain('--if-requested')
            ->and($events[1]->expression)->toBe('* * * * *');
    });
});
