<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\RecordParticipation;

use Cadence\Shared\Domain\TenantId;

final class RecordParticipationInput
{
    public function __construct(
        public readonly TenantId $tenant,
        public readonly string $raceId,
        public readonly string $editionDate,
        /** Required when the edition lists its events. */
        public readonly ?int $eventDistanceMeters,
        public readonly string $activityId,
    ) {
    }
}
