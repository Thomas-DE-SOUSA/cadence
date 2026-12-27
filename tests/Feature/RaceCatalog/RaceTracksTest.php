<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Infrastructure\Geo\GeoplateformeElevation;
use Cadence\RaceCatalog\Infrastructure\Geo\GpxRoute;
use Cadence\Shared\Clock\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fakes\FixedClock;

uses(RefreshDatabase::class);

/** A GPX of $count points going north, with the given elevations (or none). @param list<float>|null $ele */
function courseGpx(int $count, ?array $ele = null, string $tag = 'trkpt'): string
{
    $points = '';
    for ($i = 0; $i < $count; ++$i) {
        $lat = 47.55 + $i * 0.001;
        $points .= "<{$tag} lat=\"{$lat}\" lon=\"-2.48\">".($ele !== null ? "<ele>{$ele[$i % count($ele)]}</ele>" : '')."</{$tag}>\n";
    }
    $body = $tag === 'trkpt' ? "<trk><trkseg>{$points}</trkseg></trk>" : "<rte>{$points}</rte>";

    return "<?xml version=\"1.0\"?>\n<gpx version=\"1.1\" xmlns=\"http://www.topografix.com/GPX/1/1\">{$body}</gpx>";
}

beforeEach(function (): void {
    $this->app->instance(Clock::class, FixedClock::at('2026-12-27T10:00:00+00:00'));
    config(['cadence.trailfinder.admins' => ['test@example.test']]);
    $this->raceId = app(RecordListingUseCase::class)->execute(new RecordListingInput(
        'KLIKEGO', 'k-1', 'Trail de la Vilaine', 'Muzillac', '56', 47.5536, -2.4806, '2027-02-21', null, null, 'OPEN',
        [new RaceEventInput('14 km', 14000, 280, 'TRAIL', null, null), new RaceEventInput('28 km', 28000, 640, 'TRAIL', null, null)],
    ))->raceId;
    $this->upload = fn (string $gpx, int $event = 28000) => $this->post("/races/{$this->raceId}/2027-02-21/tracks", [
        'event' => $event,
        'gpx' => UploadedFile::fake()->createWithContent('parcours.gpx', $gpx),
    ]);
});

describe('Feature: Adding the course GPX of an event', function (): void {
    it('shows the course on the race page, with its D+ instead of the source figure', function (): void {
        ($this->upload)(courseGpx(12, [10, 30, 50, 70, 60, 50, 80, 100, 120, 110, 130, 150]))->assertRedirect()->assertSessionHas('status');

        $this->get("/races/{$this->raceId}/2027-02-21")->assertInertia(fn (Assert $p) => $p
            ->where('race.canEdit', true)
            ->where('race.events.1.hasTrack', true)
            ->where('race.events.1.elevationGainMeters', 170)
            ->has('race.events.1.track', 12)
            ->where('race.events.0.hasTrack', false)
            ->where('race.events.0.elevationGainMeters', 280));

        $this->get('/races?lat=47.55&lon=-2.48&radius=10')->assertInertia(fn (Assert $p) => $p
            ->where('races.0.events.1.hasTrack', true)->where('races.0.events.1.elevationGainMeters', 170));
        $this->get('/races/sources')->assertInertia(fn (Assert $p) => $p->where('stats.withTrack', 1));
    });

    it('fills in ground elevation from IGN when the GPX has none (a route drawn on a map)', function (): void {
        Http::fake([GeoplateformeElevation::ENDPOINT.'*' => fn ($request) => Http::response([
            'elevations' => array_map(static fn (int $i): float => $i * 10.0, array_keys(explode('|', (string) $request->data()['lat']))),
        ])]);

        ($this->upload)(courseGpx(6, tag: 'rtept'))->assertSessionHas('status', 'Tracé ajouté : 50 m D+.');
    });

    it('refuses a file without points, and anyone but the catalogue admins', function (): void {
        ($this->upload)('<gpx></gpx>')->assertSessionHasErrors('gpx');

        config(['cadence.trailfinder.admins' => []]);
        ($this->upload)(courseGpx(3, [0]))->assertForbidden();
    });

    it('reads tracks and routes, with or without elevation', function (): void {
        expect(GpxRoute::points(courseGpx(2, [12.5])))->toBe([['lat' => 47.55, 'lon' => -2.48, 'ele' => 12.5], ['lat' => 47.551, 'lon' => -2.48, 'ele' => 12.5]])
            ->and(GpxRoute::points(courseGpx(3, tag: 'rtept')))->toHaveCount(3)
            ->and(GpxRoute::points("<gpx><trk><trkseg><trkpt lon='2.1' lat='48.2'/></trkseg></trk></gpx>"))->toBe([['lat' => 48.2, 'lon' => 2.1, 'ele' => null]]);
    });
});

describe('Feature: Removing the course GPX of an event', function (): void {
    it('takes the course off the race page; the D+ goes back to the sources\'', function (): void {
        ($this->upload)(courseGpx(12, [10, 30, 50, 70, 60, 50, 80, 100, 120, 110, 130, 150]));
        ($this->upload)(courseGpx(4, [10, 20, 30, 40]), 14000);

        $this->delete("/races/{$this->raceId}/2027-02-21/tracks/28000")->assertRedirect()->assertSessionHas('status', 'Tracé supprimé.');

        $this->get("/races/{$this->raceId}/2027-02-21")->assertInertia(fn (Assert $p) => $p
            ->where('race.events.1.hasTrack', false)
            ->where('race.events.1.elevationGainMeters', 640)
            ->where('race.events.0.hasTrack', true));
        $this->delete("/races/{$this->raceId}/2027-02-21/tracks/28000")->assertNotFound();
    });

    it('finds the track of an event a source has rounded since', function (): void {
        ($this->upload)(courseGpx(4, [10, 20, 30, 40]));
        DB::table('race_tracks')->update(['event_distance_meters' => 28400]);

        $this->delete("/races/{$this->raceId}/2027-02-21/tracks/28000")->assertRedirect();
        expect(DB::table('race_tracks')->count())->toBe(0);
    });

    it('is for the catalogue admins only', function (): void {
        ($this->upload)(courseGpx(4, [10, 20, 30, 40]));
        config(['cadence.trailfinder.admins' => []]);

        $this->delete("/races/{$this->raceId}/2027-02-21/tracks/28000")->assertForbidden();
        expect(DB::table('race_tracks')->count())->toBe(1);
    });
});

describe('Feature: Adding the course GPX from a link', function (): void {
    beforeEach(function (): void {
        $this->gpx = courseGpx(12, [10, 30, 50, 70, 60, 50, 80, 100, 120, 110, 130, 150]);
    });

    it('fetches the course from a Tracedetrail race page, picks the event\'s, and credits it', function (): void {
        Http::fake([
            'https://tracedetrail.fr/robots.txt' => Http::response("User-agent: *\nDisallow: "),
            'https://tracedetrail.fr/fr/event/trail-de-la-vilaine-2027' => Http::response('<a href="https://tracedetrail.fr/fr/trace/111">14</a><a href="https://tracedetrail.fr/fr/trace/222">28</a><a href="https://tracedetrail.fr/fr/trace/111">again</a>'),
            'https://tracedetrail.fr/download/getCsv/111/tracedetrail' => Http::response("\u{FEFF}Distance;Altitude\n0;10\n14.2;12"),
            'https://tracedetrail.fr/download/getCsv/222/tracedetrail' => Http::response("Distance;Altitude\n0;10\n27.6;15"),
            'https://tracedetrail.fr/download/getFile/tracedetrail' => Http::response($this->gpx),
        ]);

        $this->post("/races/{$this->raceId}/2027-02-21/tracks/link", ['event' => 28000, 'url' => 'https://tracedetrail.fr/fr/event/trail-de-la-vilaine-2027'])
            ->assertRedirect()->assertSessionHas('status', 'Tracé ajouté depuis TraceDeTrail : 170 m D+.');

        Http::assertSent(fn ($r): bool => $r->url() === 'https://tracedetrail.fr/download/getFile/tracedetrail' && $r['traceID'] === '222' && $r['format'] === 'gpx');
        $this->get("/races/{$this->raceId}/2027-02-21")->assertInertia(fn (Assert $p) => $p
            ->where('race.events.1.hasTrack', true)
            ->where('race.events.1.trackSource', ['name' => 'TraceDeTrail', 'url' => 'https://tracedetrail.fr/fr/trace/222']));
    });

    it('says when a Tracedetrail course needs an account, or the page has no course of that length', function (): void {
        Http::fake([
            'https://tracedetrail.fr/robots.txt' => Http::response(''),
            'https://tracedetrail.fr/fr/event/x' => Http::response('<a href="/fr/trace/111">a</a><a href="/fr/trace/333">b</a>'),
            'https://tracedetrail.fr/download/getCsv/*' => Http::response("Distance;Altitude\n0;1\n5;2"),
            'https://tracedetrail.fr/download/getFile/tracedetrail' => Http::response(['success' => 0, 'msg' => 'Connectez-vous']),
        ]);

        $this->post("/races/{$this->raceId}/2027-02-21/tracks/link", ['event' => 28000, 'url' => 'https://tracedetrail.fr/fr/trace/444'])
            ->assertSessionHasErrors(['url' => 'Ce parcours Tracedetrail n\'est téléchargeable qu\'avec un compte : télécharge le GPX et ajoute-le avec « Ajouter le tracé GPX ».']);
        $this->post("/races/{$this->raceId}/2027-02-21/tracks/link", ['event' => 28000, 'url' => 'https://tracedetrail.fr/fr/event/x'])
            ->assertSessionHasErrors('url');
        expect(DB::table('race_tracks')->count())->toBe(0);
    });

    it('reads a direct .gpx link only where robots.txt allows it, crediting the site', function (): void {
        Http::fake([
            'https://club.example/robots.txt' => Http::response("User-agent: *\nDisallow: /prive/"),
            'https://club.example/parcours/28km.gpx' => Http::response($this->gpx),
            'https://club.example/prive/*' => Http::response($this->gpx),
        ]);

        $this->post("/races/{$this->raceId}/2027-02-21/tracks/link", ['event' => 28000, 'url' => 'https://club.example/prive/28km.gpx'])
            ->assertSessionHasErrors(['url' => 'Ce site ne permet pas de lire ses pages automatiquement.']);
        Http::assertNotSent(fn ($r): bool => str_contains($r->url(), '/prive/'));

        $this->post("/races/{$this->raceId}/2027-02-21/tracks/link", ['event' => 28000, 'url' => 'https://club.example/parcours/28km.gpx'])->assertSessionHas('status');
        expect(DB::table('race_tracks')->value('source_name'))->toBe('club.example');
    });

    it('is for the catalogue admins only', function (): void {
        config(['cadence.trailfinder.admins' => []]);
        $this->post("/races/{$this->raceId}/2027-02-21/tracks/link", ['event' => 28000, 'url' => 'https://tracedetrail.fr/fr/trace/1'])->assertForbidden();
    });
});
