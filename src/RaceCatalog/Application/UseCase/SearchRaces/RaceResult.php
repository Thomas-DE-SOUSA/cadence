<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\SearchRaces;

/** One race edition found by a search. */
final readonly class RaceResult
{
    /** @param list<RaceEventResult> $events */
    public function __construct(
        public string $raceId,
        public string $name,
        public string $city,
        public ?string $department,
        public float $latitude,
        public float $longitude,
        public string $date,
        public bool $isPast,
        public string $registrationStatus,
        public ?string $officialUrl,
        public ?string $registrationUrl,
        public int $distanceFromOriginMeters,
        public array $events,
    ) {
    }
}
