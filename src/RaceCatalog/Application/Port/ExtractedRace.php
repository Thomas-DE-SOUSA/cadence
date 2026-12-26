<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\Port;

final class ExtractedRace
{
    public const CONFIDENCES = ['HIGH', 'MEDIUM', 'LOW'];

    /** @param list<array{name: string, distanceMeters: int, elevationGainMeters: ?int, kind: string, priceCents: ?int}> $events */
    public function __construct(
        public readonly string $name,
        public readonly string $date,
        public readonly string $city,
        public readonly ?string $department,
        public readonly ?string $officialUrl,
        public readonly ?string $registrationUrl,
        public readonly array $events,
        public readonly string $confidence,
    ) {
    }
}
