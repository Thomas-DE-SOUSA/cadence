<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure\Read;

use Cadence\Activity\Infrastructure\Persistence\Eloquent\ActivityModel;
use Cadence\Shared\Domain\TenantId;
use Cadence\Training\Domain\Port\RaceCourseProvider;
use Cadence\Training\Domain\Service\CourseReading;
use Cadence\Training\Domain\Service\WeeklyGainPlan;
use Illuminate\Support\Facades\DB;

/**
 * Week by week, the D+ the plan asks for (when the target race climbs: hilly or
 * mountain) next to the D+ actually run. Read by the program page and the weekly coach.
 */
final class ProgramGainWeeks
{
    public function __construct(private readonly RaceCourseProvider $courses)
    {
    }

    /** @return list<array{weekStart: string, target: int, done: int}> empty when the race asks for no D+ work */
    public function forProgram(string $programId, TenantId $tenant): array
    {
        $course = $this->courses->forProgram($programId, $tenant);
        $peak = $course !== null ? CourseReading::of($course)['peakWeekGainMeters'] : null;
        $program = DB::table('training_programs')->where('id', $programId)->where('tenant_id', $tenant->value)->first(['start_date', 'target_race_date']);
        if ($peak === null || $program === null || $program->target_race_date === null) {
            return [];
        }
        $plan = WeeklyGainPlan::of((string) $program->start_date, (string) $program->target_race_date, $peak);
        if ($plan === []) {
            return [];
        }

        $done = [];
        $to = WeeklyGainPlan::monday($plan[count($plan) - 1]['weekStart'])->modify('+7 days')->format('Y-m-d');
        foreach (ActivityModel::query()->where('tenant_id', $tenant->value)->where('occurred_at', '>=', $plan[0]['weekStart'])->where('occurred_at', '<', $to)
            ->get(['occurred_at', 'elevation_gain_meters']) as $a) {
            $week = WeeklyGainPlan::monday((string) $a->occurred_at)->format('Y-m-d');
            $done[$week] = ($done[$week] ?? 0) + (int) $a->elevation_gain_meters;
        }

        return array_map(static fn (array $w): array => [...$w, 'done' => $done[$w['weekStart']] ?? 0], $plan);
    }
}
