<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use Cadence\RaceCatalog\Application\Port\ExtractedRace;
use Cadence\RaceCatalog\Application\Port\RaceExtractor;

final class StubRaceExtractor implements RaceExtractor
{
    public ?string $today = null;

    public function __construct(private readonly ?ExtractedRace $race)
    {
    }

    public function extract(string $url, string $pageText, string $today): ?ExtractedRace
    {
        $this->today = $today;

        return $this->race;
    }
}
