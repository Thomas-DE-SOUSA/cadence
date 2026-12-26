<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\ValueObject;

final class BoundingBox
{
    public function __construct(
        public readonly float $south,
        public readonly float $north,
        public readonly float $west,
        public readonly float $east,
    ) {
    }

    public function contains(GeoPoint $p): bool
    {
        return $p->latitude >= $this->south && $p->latitude <= $this->north
            && $p->longitude >= $this->west && $p->longitude <= $this->east;
    }
}
