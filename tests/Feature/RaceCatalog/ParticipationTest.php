<?php

declare(strict_types=1);

use Cadence\Activity\Infrastructure\Gpx\GpxActivityImporter;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\Shared\Clock\Clock;
use Cadence\Shared\Domain\TenantId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fakes\FixedClock;

uses(RefreshDatabase::class);

/** A recorded run on $day: 60 points 5 s apart going east. */
function raceDayGpx(string $day, float $lat = 47.55): string
{
    $pts = '';
    $t = strtotime("{$day}T09:00:00Z");
    for ($i = 0; $i < 60; ++$i) {
        $lon = number_format(-2.48 + $i * 0.0003, 7, '.', '');
        $pts .= "<trkpt lat=\"{$lat}\" lon=\"{$lon}\"><ele>".(20 + $i % 7).'</ele><time>'.gmdate('Y-m-d\TH:i:s\Z', $t + $i * 5).'</time></trkpt>';
    }

    return '<?xml version="1.0"?><gpx xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>'.$pts.'</trkseg></trk></gpx>';
}

beforeEach(function (): void {
    $this->app->instance(Clock::class, FixedClock::at('2026-12-27T10:00:00+00:00'));
    $this->raceId = app(RecordListingUseCase::class)->execute(new RecordListingInput(
        'KLIKEGO', 'k-ran', 'Trail de la Vilaine', 'Muzillac', '56', 47.5536, -2.4806, '2026-02-22', null, null, 'CLOSED',
        [new RaceEventInput('14 km', 14000, null, 'TRAIL', null, null), new RaceEventInput('28 km', 28000, null, 'TRAIL', null, null)],
    ))->raceId;
    $this->page = "/races/{$this->raceId}/2026-02-22";
});

describe('Feature: "J\'y ai participé" on the race page', function (): void {
    it('offers my runs of the race day, then shows my race once I picked one', function (): void {
        $mine = app(GpxActivityImporter::class)->import(raceDayGpx('2026-02-22'), TenantId::fromString('tenant-thomas'))['activityId'];

        $this->get($this->page)->assertInertia(fn (Assert $p) => $p->where('race.candidates.0.activityId', $mine)->where('race.editions.0.participation', null));

        $this->post("{$this->page}/participation", ['event' => 28000, 'activity_id' => $mine])->assertRedirect()->assertSessionHas('status');

        $this->get($this->page)->assertInertia(fn (Assert $p) => $p
            ->where('race.candidates', [])
            ->where('race.editions.0.participation.activityId', $mine)
            ->where('race.editions.0.participation.eventName', '28 km')
            ->has('race.editions.0.participation.track', 60));
        $this->get('/races?lat=47.55&lon=-2.48&radius=10&past=1')->assertInertia(fn (Assert $p) => $p->where('races.0.participated', true));
    });

    it('imports a GPX dropped in the sheet as a run, and records it', function (): void {
        $this->post("{$this->page}/participation", ['event' => 14000, 'gpx' => UploadedFile::fake()->createWithContent('vilaine.gpx', raceDayGpx('2026-02-22'))])
            ->assertSessionHas('status');

        expect(DB::table('activities')->where('tenant_id', 'tenant-thomas')->count())->toBe(1)
            ->and(DB::table('race_participations')->where('tenant_id', 'tenant-thomas')->value('event_distance_meters'))->toBe(14000);
    });

    it('refuses a run of another day, and another athlete\'s run', function (): void {
        $old = app(GpxActivityImporter::class)->import(raceDayGpx('2025-11-02'), TenantId::fromString('tenant-thomas'))['activityId'];
        $theirs = app(GpxActivityImporter::class)->import(raceDayGpx('2026-02-22', 47.6), TenantId::fromString('tenant-other'))['activityId'];

        $this->post("{$this->page}/participation", ['event' => 28000, 'activity_id' => $old])->assertSessionHasErrors('participation');
        $this->post("{$this->page}/participation", ['event' => 28000, 'activity_id' => $theirs])->assertSessionHasErrors('participation');
        expect(DB::table('race_participations')->count())->toBe(0);
    });

    it('keeps my participation to myself, and lets me remove it', function (): void {
        $mine = app(GpxActivityImporter::class)->import(raceDayGpx('2026-02-22'), TenantId::fromString('tenant-thomas'))['activityId'];
        $this->post("{$this->page}/participation", ['event' => 28000, 'activity_id' => $mine]);

        DB::table('race_participations')->update(['tenant_id' => 'tenant-other']);
        $this->get($this->page)->assertInertia(fn (Assert $p) => $p->where('race.editions.0.participation', null));
        DB::table('race_participations')->update(['tenant_id' => 'tenant-thomas']);

        $this->delete("{$this->page}/participation")->assertSessionHas('status');
        expect(DB::table('race_participations')->count())->toBe(0);
    });
});
