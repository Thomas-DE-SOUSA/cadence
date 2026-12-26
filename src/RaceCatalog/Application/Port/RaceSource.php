<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\Port;

use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;

/**
 * A place races are read from (open data, registration platform…). Adapters
 * must respect the site's robots.txt and terms of use.
 */
interface RaceSource
{
    /** Stable upper-case key, e.g. DATATOURISME. */
    public function key(): string;

    /**
     * Listings for the given sync zones (region codes, e.g. "bre", "idf").
     *
     * @param list<string> $zones
     *
     * @return iterable<RecordListingInput>
     */
    public function listings(array $zones): iterable;
}
