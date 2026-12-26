<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\Port;

final class AthleteRun
{
    /** @param list<array{0: float, 1: float}> $track [lat, lon] */
    public function __construct(
        public readonly string $id,
        public readonly string $date,
        public readonly int $distanceMeters,
        public readonly int $movingSeconds,
        public readonly ?int $elevationGainMeters,
        public readonly array $track,
    ) {
    }
}
