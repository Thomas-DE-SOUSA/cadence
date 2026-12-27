<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent;

use Cadence\RaceCatalog\Domain\Model\RaceFollow;
use Cadence\RaceCatalog\Domain\Port\RaceFollowRepository;
use Cadence\Shared\Domain\TenantId;
use Illuminate\Support\Facades\DB;

final class EloquentRaceFollowRepository implements RaceFollowRepository
{
    public function save(RaceFollow $follow): void
    {
        $s = $follow->toSnapshot();
        DB::table('race_follows')->updateOrInsert(
            ['tenant_id' => $s['tenant_id'], 'race_id' => $s['race_id'], 'edition_date' => $s['edition_date']],
            ['id' => $s['id'], 'last_status' => $s['last_status'], 'reminded' => $s['reminded'], 'followed_at' => $follow->followedAt->format('Y-m-d H:i:s')],
        );
    }

    public function remove(TenantId $tenant, string $raceId, string $editionDate): void
    {
        DB::table('race_follows')->where('tenant_id', $tenant->value)->where('race_id', $raceId)->where('edition_date', $editionDate)->delete();
    }

    public function of(TenantId $tenant, string $raceId, string $editionDate): ?RaceFollow
    {
        $row = DB::table('race_follows')->where('tenant_id', $tenant->value)->where('race_id', $raceId)->where('edition_date', $editionDate)->first();

        return $row !== null ? self::follow($row) : null;
    }

    public function all(): array
    {
        return array_values(DB::table('race_follows')->orderBy('edition_date')->get()->map(static fn (\stdClass $row): RaceFollow => self::follow($row))->all());
    }

    public function moveEdition(string $raceId, string $fromDate, string $toDate): void
    {
        DB::table('race_follows')->where('race_id', $raceId)->where('edition_date', $fromDate)->update(['edition_date' => $toDate]);
        DB::table('race_alerts')->where('race_id', $raceId)->where('edition_date', $fromDate)->update(['edition_date' => $toDate]);
    }

    private static function follow(\stdClass $row): RaceFollow
    {
        return RaceFollow::fromSnapshot([
            'id' => (string) $row->id,
            'tenant_id' => (string) $row->tenant_id,
            'race_id' => (string) $row->race_id,
            'edition_date' => substr((string) $row->edition_date, 0, 10),
            'last_status' => (string) $row->last_status,
            'reminded' => (bool) $row->reminded,
            'followed_at' => (string) $row->followed_at,
        ]);
    }
}
