<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\Port;

/** Reads a race out of a page's text (an AI behind it). */
interface RaceExtractor
{
    /** @param string $today Y-m-d, to date "dimanche 14 mars" */
    public function extract(string $url, string $pageText, string $today): ?ExtractedRace;
}
