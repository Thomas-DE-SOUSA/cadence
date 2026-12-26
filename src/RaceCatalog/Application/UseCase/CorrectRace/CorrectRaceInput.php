<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\CorrectRace;

/**
 * Only the fields given are corrected (and locked). A link set to null is
 * corrected to "none".
 */
final class CorrectRaceInput
{
    /**
     * @param array{name?: string, city?: string}                                       $race
     * @param array{date?: string, official_url?: ?string, registration_url?: ?string} $edition
     * @param list<CorrectedEventInput>|null                                            $events  null = events left as they are
     */
    public function __construct(
        public readonly string $raceId,
        public readonly string $year,
        public readonly array $race,
        public readonly array $edition,
        public readonly ?array $events,
    ) {
    }
}
