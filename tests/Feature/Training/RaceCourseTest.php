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
