<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure\Provider;

use Cadence\Activity\Infrastructure\Persistence\Eloquent\ActivityModel;
use Cadence\Shared\Domain\TenantId;
use Cadence\Training\Domain\Port\RunHistoryProvider;

final class EloquentRunHistoryProvider implements RunHistoryProvider
{
    public function runsFor(TenantId $tenant): array
    {
        $runs = [];
        foreach (ActivityModel::query()->where('tenant_id', $tenant->value)->orderByDesc('occurred_at')->get(['occurred_at', 'distance_meters', 'moving_seconds']) as $m) {
            if ((int) $m->distance_meters > 0) {
                $runs[] = ['date' => substr((string) $m->occurred_at, 0, 10), 'meters' => (int) $m->distance_meters, 'seconds' => (int) $m->moving_seconds];
            }
        }

        return $runs;
    }

    public function raceDaySplits(TenantId $tenant, string $date, int $raceMeters): ?array
    {
        $run = ActivityModel::query()->where('tenant_id', $tenant->value)->whereDate('occurred_at', $date)
            ->orderByDesc('distance_meters')->first(['distance_meters', 'splits']);
        if ($run === null || (int) $run->distance_meters < $raceMeters * 0.8) {
            return null;
        }
        $splits = [];
        foreach ((array) $run->splits as $s) {
            if (is_array($s) && (int) ($s['distance_meters'] ?? 0) > 0) {
                $splits[] = ['meters' => (int) $s['distance_meters'], 'seconds' => (int) ($s['duration_seconds'] ?? 0)];
            }
        }

        return $splits === [] ? null : $splits;
    }
}
