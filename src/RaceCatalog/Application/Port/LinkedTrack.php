<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\Port;

/** A course GPX read from a link, with whom to credit it. */
final class LinkedTrack
{
    /** @param list<array{lat: float, lon: float, ele: ?float}> $route */
    public function __construct(
        public readonly array $route,
        public readonly string $sourceName,
        public readonly string $sourceUrl,
    ) {
    }
}
