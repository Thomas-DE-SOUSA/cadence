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
