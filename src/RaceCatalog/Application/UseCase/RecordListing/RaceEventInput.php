<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\RecordListing;

final readonly class RaceEventInput
{
    public function __construct(
        public string $name,
        public int $distanceMeters,
        public ?int $elevationGainMeters,
        public string $kind,
        public ?string $startTime,
        public ?int $priceCents,
    ) {
    }
}
