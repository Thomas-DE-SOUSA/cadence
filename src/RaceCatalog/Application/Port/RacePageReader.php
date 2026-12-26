<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\Port;

/**
 * Reads a web page given by the athlete, politely: never a page its site's
 * robots.txt disallows.
 */
interface RacePageReader
{
    /**
     * @return string the page as plain text (structured data kept)
     *
     * @throws \Cadence\RaceCatalog\Domain\Exception\LinkRejected PAGE_FORBIDDEN, PAGE_UNREADABLE
     */
    public function read(string $url): string;
}
