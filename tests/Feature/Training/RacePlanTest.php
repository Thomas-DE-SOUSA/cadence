<?php

declare(strict_types=1);

use Cadence\Shared\Clock\Clock;
use Cadence\Training\Infrastructure\Persistence\Eloquent\TrainingProgramModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fakes\FixedClock;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, FixedClock::at('2027-01-20T10:00:00+00:00'));
    $this->post('/program', [
        'name' => 'St Valentin', 'goal' => '26 km', 'target_race_name' => 'St Valentin Forever Run', 'target_race_date' => '2027-02-13',
        'start_date' => '2027-01-04', 'end_date' => '2027-02-13', 'priority' => 'A',
        'objectives' => [['type' => 'RACE_TIME', 'label' => 'St Valentin en 2h15', 'target_distance_meters' => 26550, 'target_seconds' => 8100]],
    ]);
    $this->id = (string) TrainingProgramModel::query()->value('id');
    $this->tenant = (string) TrainingProgramModel::query()->value('tenant_id');
    $this->run = function (string $date, int $meters, int $seconds): void {
        DB::table('activities')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => $this->tenant, 'occurred_at' => "{$date} 09:00:00", 'source' => 'MANUAL',
            'distance_meters' => $meters, 'moving_seconds' => $seconds, 'elapsed_seconds' => $seconds, 'elevation_gain_meters' => 0, 'splits' => '[]', 'best_efforts' => '[]',
            'average_pace_seconds_per_km' => $seconds / ($meters / 1000), 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    };
});

function savePlan(object $test, array $overrides = []): \Illuminate\Testing\TestResponse
{
    return $test->put("/program/{$test->id}/race-plan", [
        'target_seconds' => 7920,
        'locks' => ['22000' => 360],
        'markers' => [['id' => 'm1', 'at_meters' => 13000, 'kind' => 'AID', 'label' => 'Ravito 1 : eau']],
        'start_time' => '09:30',
        'mud' => 1,
        'wind' => 0,
        'gel_every_minutes' => 40,
        ...$overrides,
    ]);
}

describe('Feature: Race plan', function (): void {
    it('shows the plan paced on the target, without an estimate when no run is logged', function (): void {
        $this->get("/program/{$this->id}/race-plan")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('RacePlan')
            ->where('plan.targetSeconds', 8100)
            ->has('plan.kilometres', 27)
            ->where('plan.kilometres.26.elapsedSeconds', 8100)
            ->where('plan.realistic', null)
            ->where('plan.gelEveryMinutes', 40)
            ->where('plan.actual', null));
    });

    it('estimates a realistic range from the runs, with its history and key sessions', function (): void {
        ($this->run)('2026-12-20', 10000, 2555);
        ($this->run)('2027-01-10', 16000, 5280);
        ($this->run)('2027-01-17', 20000, 6620);

        $this->get("/program/{$this->id}/race-plan")->assertInertia(fn (Assert $p) => $p
            ->has('plan.realistic.lowSeconds')
            ->where('plan.realistic.basis.0', '10 km en 42:35 (20 déc.)')
            ->has('plan.realistic.history', 3)
            ->where('plan.realistic.keySessions.0.title', 'Sortie longue 20 km'));
    });

    it('saves the plan, moves the race-time objective to the new target and records the event', function (): void {
        savePlan($this)->assertRedirect()->assertSessionHasNoErrors();

        $this->get("/program/{$this->id}/race-plan")->assertInertia(fn (Assert $p) => $p
            ->where('plan.targetSeconds', 7920)
            ->where('plan.locks.22000', 360)
            ->where('plan.markers.0.atMeters', 13000)
            ->where('plan.startTime', '09:30')
            ->where('plan.conditions.mud', 1));
        $this->get("/program/{$this->id}")->assertInertia(fn (Assert $p) => $p->where('program.objectiveTargets.0.seconds', 7920));
        expect(DB::table('outbox_events')->where('event_name', 'program.race-plan-revised')->count())->toBe(1);
    });

    it('refuses a malformed plan', function (): void {
        savePlan($this, ['start_time' => '25:99'])->assertSessionHasErrors('start_time');
        savePlan($this, ['markers' => [['id' => 'm1', 'at_meters' => 13000, 'kind' => 'BOMB', 'label' => 'x']]])->assertSessionHasErrors('markers.0.kind');
        savePlan($this, ['locks' => ['500' => 300]])->assertSessionHasErrors('race_plan');
    });

    it('needs a race-time objective', function (): void {
        $this->put("/program/{$this->id}/objectives", ['objectives' => []]);

        $this->get("/program/{$this->id}/race-plan")->assertInertia(fn (Assert $p) => $p->where('plan', null));
        savePlan($this)->assertSessionHasErrors('race_plan');
    });

    it('compares the plan with the race-day run once it is over', function (): void {
        $this->app->instance(Clock::class, FixedClock::at('2027-02-14T10:00:00+00:00'));
        $splits = array_map(static fn (int $i): array => ['index' => $i, 'distance_meters' => 1000, 'duration_seconds' => 305, 'elevation_meters' => 0], range(1, 26));
        DB::table('activities')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => $this->tenant, 'occurred_at' => '2027-02-13 09:30:00', 'source' => 'MANUAL',
            'distance_meters' => 26000, 'moving_seconds' => 7930, 'elapsed_seconds' => 7930, 'elevation_gain_meters' => 0, 'best_efforts' => '[]', 'average_pace_seconds_per_km' => 305,
            'splits' => json_encode($splits), 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get("/program/{$this->id}/race-plan")->assertInertia(fn (Assert $p) => $p
            ->has('plan.actual', 26)
            ->where('plan.actual.25.elapsedSeconds', 7930));
    });

    it('cannot read or change another athlete\'s plan', function (): void {
        DB::table('training_programs')->where('id', $this->id)->update(['tenant_id' => 'tenant-other']);

        $this->get("/program/{$this->id}/race-plan")->assertNotFound();
        savePlan($this)->assertNotFound();
    });
});
