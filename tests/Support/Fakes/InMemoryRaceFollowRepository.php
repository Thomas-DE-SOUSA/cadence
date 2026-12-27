<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use Cadence\RaceCatalog\Domain\Model\RaceFollow;
use Cadence\RaceCatalog\Domain\Port\RaceFollowRepository;
use Cadence\Shared\Domain\TenantId;

final class InMemoryRaceFollowRepository implements RaceFollowRepository
{
    /** @var array<string, RaceFollow> */
    public array $follows = [];

    public function save(RaceFollow $follow): void
    {
        $this->follows[self::key($follow->tenant->value, $follow->raceId, $follow->editionDate)] = RaceFollow::fromSnapshot($follow->toSnapshot());
    }

    public function remove(TenantId $tenant, string $raceId, string $editionDate): void
    {
        unset($this->follows[self::key($tenant->value, $raceId, $editionDate)]);
    }

    public function of(TenantId $tenant, string $raceId, string $editionDate): ?RaceFollow
    {
        $f = $this->follows[self::key($tenant->value, $raceId, $editionDate)] ?? null;

        return $f !== null ? RaceFollow::fromSnapshot($f->toSnapshot()) : null;
    }

    public function all(): array
    {
        return array_values(array_map(static fn (RaceFollow $f): RaceFollow => RaceFollow::fromSnapshot($f->toSnapshot()), $this->follows));
    }

    public function moveEdition(string $raceId, string $fromDate, string $toDate): void
    {
        foreach ($this->follows as $key => $f) {
            if ($f->raceId === $raceId && $f->editionDate === $fromDate) {
                unset($this->follows[$key]);
                $this->save(RaceFollow::fromSnapshot([...$f->toSnapshot(), 'edition_date' => $toDate]));
            }
        }
    }

    private static function key(string $tenant, string $raceId, string $date): string
    {
        return "{$tenant}|{$raceId}|{$date}";
    }
}
