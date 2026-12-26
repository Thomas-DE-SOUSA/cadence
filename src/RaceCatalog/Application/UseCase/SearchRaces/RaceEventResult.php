<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\SearchRaces;

final readonly class RaceEventResult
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
