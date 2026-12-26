<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\SearchRaces;

final readonly class SearchRacesInput
{
    /** @param list<string> $kinds */
    public function __construct(
        public float $latitude,
        public float $longitude,
        public int $radiusKm,
        public ?string $from,
        public ?string $to,
        public ?int $minDistanceKm,
        public ?int $maxDistanceKm,
        public ?int $maxElevationGain,
        public array $kinds,
        public bool $openOnly,
        public bool $includePast,
        public ?string $query,
    ) {
    }
}
