<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Provider;

use Cadence\Activity\Infrastructure\Persistence\Eloquent\ActivityModel;
use Cadence\RaceCatalog\Application\Port\AthleteRun;
use Cadence\RaceCatalog\Application\Port\AthleteRuns;
use Cadence\Shared\Domain\TenantId;
use DateTimeImmutable;

/** Read-only bridge to the Activity context: the athlete's runs. */
final class ActivityAthleteRuns implements AthleteRuns
{
    public function ofId(TenantId $tenant, string $activityId): ?AthleteRun
    {
        $m = ActivityModel::query()->where('tenant_id', $tenant->value)->whereKey($activityId)->first();

        return $m === null ? null : self::run($m);
    }

    public function around(TenantId $tenant, string $date, int $days): array
    {
        $day = new DateTimeImmutable($date);

        return array_values(ActivityModel::query()->where('tenant_id', $tenant->value)
            ->whereBetween('occurred_at', [$day->modify("-{$days} days")->format('Y-m-d 00:00:00'), $day->modify("+{$days} days")->format('Y-m-d 23:59:59')])
            ->get()
            ->map(static fn (ActivityModel $m): AthleteRun => self::run($m))
            ->sortBy(static fn (AthleteRun $r): int => abs((new DateTimeImmutable($r->date))->getTimestamp() - $day->getTimestamp()))
            ->all());
    }

    private static function run(ActivityModel $m): AthleteRun
    {
        /** @var list<array{0: float, 1: float}>|null $track */
        $track = $m->track;

        return new AthleteRun(
            $m->id,
            substr((string) $m->occurred_at, 0, 10),
            (int) $m->distance_meters,
            (int) $m->moving_seconds,
            $m->elevation_gain_meters,
            $track ?? [],
        );
    }
}
