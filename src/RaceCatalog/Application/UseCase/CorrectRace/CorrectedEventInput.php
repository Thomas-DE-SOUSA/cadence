<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\CorrectRace;

final class CorrectedEventInput
{
    public function __construct(
        public readonly string $name,
        public readonly int $distanceMeters,
        public readonly ?int $elevationGainMeters,
    ) {
    }
}
