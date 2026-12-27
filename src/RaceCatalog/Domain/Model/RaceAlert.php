<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Model;

use Cadence\RaceCatalog\Domain\Enum\AlertKind;
use Cadence\Shared\Domain\TenantId;
use DateTimeImmutable;

/**
 * One alert about a followed edition, shown until the athlete has seen it.
 *
 * @phpstan-type RaceAlertSnapshot array{id: string, tenant_id: string, race_id: string, edition_date: string, kind: string, raised_at: string}
 */
final class RaceAlert
{
    private function __construct(
        public readonly string $id,
        public readonly TenantId $tenant,
        public readonly string $raceId,
        public readonly string $editionDate,
        public readonly AlertKind $kind,
        public readonly DateTimeImmutable $raisedAt,
    ) {
    }

    public static function raise(string $id, RaceFollow $follow, AlertKind $kind, DateTimeImmutable $now): self
    {
        return new self($id, $follow->tenant, $follow->raceId, $follow->editionDate, $kind, $now);
    }

    /** @return RaceAlertSnapshot */
    public function toSnapshot(): array
    {
        return ['id' => $this->id, 'tenant_id' => $this->tenant->value, 'race_id' => $this->raceId, 'edition_date' => $this->editionDate, 'kind' => $this->kind->value, 'raised_at' => $this->raisedAt->format(DATE_ATOM)];
    }
}
