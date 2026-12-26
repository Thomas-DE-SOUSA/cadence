<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\AddRaceByLink;

use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;

/** What a page says, ready to be added; and the catalogue race it would be merged into. */
final class RaceDraft
{
    /** @param array{raceId: string, name: string, date: string}|null $duplicateOf */
    public function __construct(
        public readonly RecordListingInput $listing,
        public readonly string $confidence,
        public readonly ?array $duplicateOf,
    ) {
    }
}
