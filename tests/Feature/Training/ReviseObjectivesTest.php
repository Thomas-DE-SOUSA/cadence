<?php

declare(strict_types=1);

use Cadence\Shared\Clock\Clock;
use Cadence\Training\Infrastructure\Persistence\Eloquent\TrainingProgramModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fakes\FixedClock;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, FixedClock::at('2026-12-28T10:00:00+00:00'));
    $this->post('/program', [
        'name' => 'St Valentin', 'goal' => '26 km', 'target_race_name' => 'St Valentin Forever Run', 'target_race_date' => '2027-02-13',
        'start_date' => '2027-01-04', 'end_date' => '2027-02-13', 'priority' => 'A', 'objectives' => [],
    ]);
    $this->id = (string) TrainingProgramModel::query()->value('id');
});

describe('Feature: Revising a program\'s objectives', function (): void {
    it('replaces the objectives and shows the pacing plan of the race time', function (): void {
        $this->put("/program/{$this->id}/objectives", ['objectives' => [
            ['type' => 'RACE_TIME', 'label' => '26,5 km en 2h15', 'target_distance_meters' => 26550, 'target_seconds' => 8100],
            ['type' => 'LONGEST_RUN', 'label' => 'Sortie de 20 km', 'target_distance_meters' => 20000],
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $this->get("/program/{$this->id}")->assertInertia(fn (Assert $p) => $p
            ->has('program.objectives', 2)
            ->where('program.objectiveTargets.0.seconds', 8100)
            ->where('racePlan.targetSeconds', 8100)
            ->where('racePlan.label', '26,5 km en 2h15'));
        $this->get("/program/{$this->id}/race-plan")->assertInertia(fn (Assert $p) => $p
            ->has('plan.kilometres', 27)
            ->where('plan.kilometres.26.elapsedSeconds', 8100));
        expect(DB::table('outbox_events')->where('event_name', 'program.objectives-revised')->count())->toBe(1);
    });

    it('can remove every objective, and refuses one without a label', function (): void {
        $this->put("/program/{$this->id}/objectives", ['objectives' => []])->assertSessionHasNoErrors();
        $this->put("/program/{$this->id}/objectives", ['objectives' => [['type' => 'RACE_TIME', 'label' => '']]])->assertSessionHasErrors('objectives.0.label');

        $this->get("/program/{$this->id}")->assertInertia(fn (Assert $p) => $p->has('program.objectives', 0)->where('racePlan', null));
    });

    it('cannot touch another athlete\'s program', function (): void {
        DB::table('training_programs')->where('id', $this->id)->update(['tenant_id' => 'tenant-other']);

        $this->put("/program/{$this->id}/objectives", ['objectives' => []])->assertNotFound();
    });
});
