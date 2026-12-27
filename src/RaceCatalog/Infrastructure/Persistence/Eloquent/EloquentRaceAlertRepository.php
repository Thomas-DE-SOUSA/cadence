<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent;

use Cadence\RaceCatalog\Domain\Model\RaceAlert;
use Cadence\RaceCatalog\Domain\Port\RaceAlertRepository;
use Cadence\Shared\Domain\TenantId;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class EloquentRaceAlertRepository implements RaceAlertRepository
{
    public function add(RaceAlert $alert): void
    {
        $s = $alert->toSnapshot();
        DB::table('race_alerts')->insert([...$s, 'raised_at' => $alert->raisedAt->format('Y-m-d H:i:s'), 'read_at' => null]);
    }

    public function markRead(TenantId $tenant, string $alertId, DateTimeImmutable $at): void
    {
        DB::table('race_alerts')->where('tenant_id', $tenant->value)->where('id', $alertId)->whereNull('read_at')->update(['read_at' => $at->format('Y-m-d H:i:s')]);
    }

    public function unreadCount(TenantId $tenant): int
    {
        return DB::table('race_alerts')->where('tenant_id', $tenant->value)->whereNull('read_at')->count();
    }
}
