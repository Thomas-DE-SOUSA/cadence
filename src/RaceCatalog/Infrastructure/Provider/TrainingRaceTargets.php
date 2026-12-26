<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Provider;

use Cadence\Shared\Domain\TenantId;
use Illuminate\Support\Facades\DB;

/**
 * Read-only bridge to Training: which races the athlete already targets (a
 * training program names the race and its date). Matched on name + date, the
 * way "Mon objectif" creates the program.
 */
final class TrainingRaceTargets
{
    /** @return array<string, string> "name|date" → program id */
    public function forTenant(TenantId $tenant): array
    {
        $targets = [];
        foreach (DB::table('training_programs')->where('tenant_id', $tenant->value)->whereNotNull('target_race_name')->whereNull('deleted_at')
            ->get(['id', 'target_race_name', 'target_race_date']) as $row) {
            $targets[self::key((string) $row->target_race_name, substr((string) $row->target_race_date, 0, 10))] = (string) $row->id;
        }

        return $targets;
    }

    public static function key(string $name, string $date): string
    {
        return mb_strtolower(trim($name)).'|'.$date;
    }
}
