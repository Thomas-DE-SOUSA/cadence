<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\RecordListing;

/** One race edition as a source lists it (FFA calendar, registration platform…). */
final readonly class RecordListingInput
{
    /** @param list<RaceEventInput> $events */
    public function __construct(
        public string $source,
        public string $externalId,
        public string $name,
        public string $city,
        public ?string $department,
        public float $latitude,
        public float $longitude,
        public string $date,
        public ?string $officialUrl,
        public ?string $registrationUrl,
        public string $registrationStatus,
        public array $events,
    ) {
    }
}
