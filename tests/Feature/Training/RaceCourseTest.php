<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\UseCase\AttachTrack\AttachTrackInput;
use Cadence\RaceCatalog\Application\UseCase\AttachTrack\AttachTrackUseCase;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\Shared\Clock\Clock;
use Cadence\Training\Domain\Port\CyclePlanner;
use Cadence\Training\Domain\ValueObject\PlannedCycle;
use Cadence\Training\Domain\ValueObject\PlannedSessionData;
use Cadence\Training\Domain\ValueObject\PlannerContext;
use Cadence\Training\Infrastructure\Persistence\Eloquent\TrainingProgramModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fakes\FixedClock;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, FixedClock::at('2026-12-27T10:00:00+00:00'));
    $this->raceId = app(RecordListingUseCase::class)->execute(new RecordListingInput(
        'KLIKEGO', 'k-1', 'Trail des Crêtes', 'Muzillac', '56', 47.5536, -2.4806, '2027-04-11', null, null, 'OPEN',
        [new RaceEventInput('12 km', 12000, 250, 'TRAIL', null, null), new RaceEventInput('25 km', 25000, 1100, 'TRAIL', null, null)],
    ))->raceId;

    $this->planned = null;
    $this->app->bind(CyclePlanner::class, fn (): CyclePlanner => new class($this) implements CyclePlanner
    {
        public function __construct(private object $test)
        {
        }

        public function plan(PlannerContext $context): PlannedCycle
        {
            $this->test->planned = $context;

            return new PlannedCycle('C1', 'Base', [new PlannedSessionData(0, 'EASY', 'Footing', '40 min', 8000, 2400, 300)]);
        }
    });

    // What "Mon objectif" on the race page sends.
    $this->objective = fn (string $event, array $objectives = []) => $this->post('/program', [
        'name' => 'Trail des Crêtes', 'goal' => "Trail des Crêtes — {$event}", 'target_race_name' => 'Trail des Crêtes', 'target_race_date' => '2027-04-11',
        'start_date' => '2027-01-04', 'end_date' => '2027-04-11', 'priority' => 'A', 'objectives' => $objectives,
    ]);
});

describe('Feature: Preparing for the course of the target race', function (): void {
    it('gives the planner the chosen event\'s course and what it asks of training', function (): void {
        ($this->objective)('25 km')->assertRedirect();
        $id = (string) TrainingProgramModel::query()->value('id');

        $this->post("/program/{$id}/generate-cycle", ['start_date' => '2027-01-04', 'weeks' => 1])->assertRedirect("/program/{$id}");

        expect($this->planned->courseBrief)->toStartWith('Trail des Crêtes — 25 km : 25 km, 1100 m D+ (44 m/km), trail')
            ->toContain('côtes longues')->toContain('1100 m les semaines les plus chargées');
    });

    it('reads the climbs from the GPX added to the race, and shows the course on the program', function (): void {
        $route = [];
        foreach ([[0, 100], [0.04, 100], [0.08, 600], [0.20, 100]] as $k => [$dLat, $e]) {
            $route[] = ['lat' => 47.0 + $dLat, 'lon' => -2.0, 'ele' => (float) $e];
        }
        app(AttachTrackUseCase::class)->execute(new AttachTrackInput($this->raceId, '2027-04-11', 25000, $route));
        ($this->objective)('25 km', [['type' => 'RACE_TIME', 'label' => '25 km en 2:45:00', 'target_distance_meters' => 25000, 'target_seconds' => 9900]])->assertRedirect();
        $id = (string) TrainingProgramModel::query()->value('id');

        $this->get("/program/{$id}")->assertInertia(fn (Assert $p) => $p
            ->where('course.eventName', '25 km')
            ->where('course.elevationGainMeters', 500)
            ->where('course.longestClimb.gainMeters', 500)
            ->where('course.steepestKm.gradePercent', 11)
            ->has('course.profile', 4)
            ->has('course.advice'));
    });

    it('stays out of programs that do not target a catalogued race', function (): void {
        $this->post('/program', ['name' => 'Bloc 10 km', 'goal' => 'Sub 40', 'start_date' => '2027-01-04', 'priority' => 'B', 'objectives' => []])->assertRedirect();
        $id = (string) TrainingProgramModel::query()->value('id');

        $this->post("/program/{$id}/generate-cycle", ['start_date' => '2027-01-04', 'weeks' => 1]);

        expect($this->planned->courseBrief)->toBe('');
        $this->get("/program/{$id}")->assertInertia(fn (Assert $p) => $p->where('course', null));
    });
});

describe('Feature: Pointing an existing program at a catalogued race', function (): void {
    beforeEach(function (): void {
        $this->post('/program', ['name' => 'Prépa trail', 'goal' => 'Finir sans marcher', 'start_date' => '2027-01-04', 'priority' => 'A', 'objectives' => []])->assertRedirect();
        $this->programId = (string) TrainingProgramModel::query()->value('id');
    });

    it('finds upcoming races by name or town, with their events', function (): void {
        $this->getJson('/races/find?q=cretes')->assertOk()
            ->assertJsonPath('races.0.name', 'Trail des Crêtes')
            ->assertJsonPath('races.0.date', '2027-04-11')
            ->assertJsonPath('races.0.events.1', ['name' => '25 km', 'distanceMeters' => 25000, 'elevationGainMeters' => 1100]);
        $this->getJson('/races/find?q=muzillac trail')->assertJsonCount(1, 'races');
        $this->getJson('/races/find?q=lorette')->assertJsonCount(0, 'races');
        $this->getJson('/races/find?q=c')->assertJsonCount(0, 'races');
    });

    it('rattaches the race and its event: the plan then prepares that course', function (): void {
        $this->get("/program/{$this->programId}")->assertInertia(fn (Assert $p) => $p->where('course', null));

        $this->patch("/program/{$this->programId}/race", ['race_name' => 'Trail des Crêtes', 'race_date' => '2027-04-11', 'event_meters' => 12000])
            ->assertRedirect()->assertSessionHas('status', 'Course rattachée au programme.');

        $this->get("/program/{$this->programId}")->assertInertia(fn (Assert $p) => $p
            ->where('course.eventName', '12 km')
            ->where('course.terrain', 'ROLLING')
            ->where('program.targetRaceName', 'Trail des Crêtes'));
        expect(DB::table('outbox_events')->where('event_name', 'program.race-targeted')->count())->toBe(1);

        // Changing the event later.
        $this->patch("/program/{$this->programId}/race", ['race_name' => 'Trail des Crêtes', 'race_date' => '2027-04-11', 'event_meters' => 25000]);
        $this->get("/program/{$this->programId}")->assertInertia(fn (Assert $p) => $p->where('course.eventName', '25 km'));
    });

    it('remembers the event chosen with "Mon objectif", whatever the goal says', function (): void {
        $this->post('/program', [
            'name' => 'Crêtes', 'goal' => 'Mon gros objectif', 'target_race_name' => 'Trail des Crêtes', 'target_race_date' => '2027-04-11',
            'target_race_event_meters' => 12000, 'start_date' => '2027-01-04', 'priority' => 'A', 'objectives' => [],
        ]);
        $id = (string) TrainingProgramModel::query()->where('name', 'Crêtes')->value('id');

        $this->get("/program/{$id}")->assertInertia(fn (Assert $p) => $p->where('course.eventName', '12 km'));
    });

    it('refuses a bad race and keeps programs to their owner', function (): void {
        $this->patch("/program/{$this->programId}/race", ['race_name' => '', 'race_date' => '11/04/2027'])->assertSessionHasErrors(['race_name', 'race_date']);
        $this->patch('/program/01a2b440-a0aa-7279-93eb-395fad63cbb2/race', ['race_name' => 'Trail des Crêtes', 'race_date' => '2027-04-11', 'event_meters' => 12000])->assertNotFound();

        DB::table('training_programs')->where('id', $this->programId)->update(['tenant_id' => 'tenant-someone-else']);
        $this->patch("/program/{$this->programId}/race", ['race_name' => 'Trail des Crêtes', 'race_date' => '2027-04-11', 'event_meters' => 12000])->assertNotFound();
    });
});

describe('Feature: The coaches read the course of the target race', function (): void {
    it('gives the weekly coach the course of the current program\'s race', function (): void {
        ($this->objective)('25 km')->assertRedirect();
        $tenant = Cadence\Shared\Domain\TenantId::fromString((string) TrainingProgramModel::query()->value('tenant_id'));

        $goal = app(Cadence\Coaching\Domain\Port\AthleteGoalProvider::class)->currentGoal($tenant);

        expect($goal?->courseBrief)->toStartWith('Trail des Crêtes — 25 km : 25 km, 1100 m D+');
    });
});

describe('Feature: D+ week by week', function (): void {
    it('shows the D+ run each week against the plan, and tells the weekly coach', function (): void {
        ($this->objective)('25 km')->assertRedirect(); // 1100 m D+ over 25 km: hilly, peak 1100 m a week
        $id = (string) TrainingProgramModel::query()->value('id');
        $tenant = (string) TrainingProgramModel::query()->value('tenant_id');
        foreach ([['2027-01-05', 300], ['2027-01-09', 250], ['2027-01-13', 900]] as $n => [$day, $gain]) {
            DB::table('activities')->insert(['id' => "01a2b440-a0aa-7279-93eb-395fad63cc0{$n}", 'tenant_id' => $tenant, 'occurred_at' => "{$day} 08:00:00", 'source' => 'MANUAL',
                'distance_meters' => 15000, 'moving_seconds' => 5400, 'elapsed_seconds' => 5400, 'elevation_gain_meters' => $gain, 'average_pace_seconds_per_km' => 360, 'splits' => '[]', 'best_efforts' => '[]', 'version' => 1]);
        }

        $this->get("/program/{$id}")->assertInertia(fn (Assert $p) => $p
            ->has('gainWeeks', 14)
            ->where('gainWeeks.0', ['weekStart' => '2027-01-04', 'target' => 550, 'done' => 550])
            ->where('gainWeeks.1.done', 900)
            ->where('gainWeeks.13', ['weekStart' => '2027-04-05', 'target' => 350, 'done' => 0])
            ->where('currentWeek', '2026-12-21'));

        $goal = app(Cadence\Coaching\Domain\Port\AthleteGoalProvider::class)->currentGoal(Cadence\Shared\Domain\TenantId::fromString($tenant));
        expect($goal?->gainWeeks[1])->toBe(['weekStart' => '2027-01-11', 'target' => 600, 'done' => 900]);
    });

    it('has no D+ plan for a race that does not climb', function (): void {
        ($this->objective)('12 km')->assertRedirect(); // 250 m over 12 km: rolling
        $id = (string) TrainingProgramModel::query()->value('id');

        $this->get("/program/{$id}")->assertInertia(fn (Assert $p) => $p->where('gainWeeks', []));
    });
});
