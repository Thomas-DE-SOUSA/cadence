<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\RecordListing;

use Cadence\RaceCatalog\Domain\Enum\ListingOutcome;

final readonly class RecordListingOutput
{
    public function __construct(public string $raceId, public ListingOutcome $outcome)
    {
    }
}
