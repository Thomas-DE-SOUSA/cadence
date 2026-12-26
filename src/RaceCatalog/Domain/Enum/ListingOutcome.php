<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Enum;

/** What a source listing did to the catalogue. */
enum ListingOutcome: string
{
    case DISCOVERED = 'DISCOVERED';
    case EDITION_ADDED = 'EDITION_ADDED';
    case REVISED = 'REVISED';
    case UNCHANGED = 'UNCHANGED';
}
