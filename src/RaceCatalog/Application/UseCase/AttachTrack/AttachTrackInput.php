<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\AttachTrack;

final class AttachTrackInput
{
    /** @param list<array{lat: float, lon: float, ele: ?float}> $route the GPX points, in course order */
    public function __construct(
        public readonly string $raceId,
        public readonly string $editionDate,
        public readonly int $eventDistanceMeters,
        public readonly array $route,
        public readonly ?string $sourceName = null,
        public readonly ?string $sourceUrl = null,
    ) {
    }
}
