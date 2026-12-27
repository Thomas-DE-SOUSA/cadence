<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Read;

use Cadence\Shared\Domain\TenantId;
use Illuminate\Support\Facades\DB;

/** The athlete's unseen alerts, newest first, with the race they are about. */
final class RaceAlertsView
{
    /** @return list<array{id: string, kind: string, raceId: string, date: string, raceName: string, city: string}> */
    public static function unread(TenantId $tenant): array
    {
        return array_values(DB::table('race_alerts')->join('races', 'races.id', '=', 'race_alerts.race_id')
            ->where('race_alerts.tenant_id', $tenant->value)->whereNull('race_alerts.read_at')
            ->orderByDesc('race_alerts.raised_at')->limit(20)
            ->get(['race_alerts.id', 'race_alerts.kind', 'race_alerts.race_id', 'race_alerts.edition_date', 'races.name', 'races.city'])
            ->map(static fn (object $r): array => [
                'id' => (string) $r->id,
                'kind' => (string) $r->kind,
                'raceId' => (string) $r->race_id,
                'date' => substr((string) $r->edition_date, 0, 10),
                'raceName' => (string) $r->name,
                'city' => (string) $r->city,
            ])->all());
    }
}
