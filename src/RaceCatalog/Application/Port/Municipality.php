<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\Port;

use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;

/** A French municipality as the geocoder knows it. */
final class Municipality
{
    public function __construct(
        public readonly GeoPoint $location,
        /** Official name ("Saint-Brieuc"); null when the geocoder does not give it. */
        public readonly ?string $officialName,
    ) {
    }
}
