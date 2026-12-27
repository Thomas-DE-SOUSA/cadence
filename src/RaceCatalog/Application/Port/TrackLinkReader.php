<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\Port;

/**
 * Fetches the course of one event from a link the athlete gives (a course page,
 * a race page listing several courses, or a .gpx file), politely and once.
 */
interface TrackLinkReader
{
    /**
     * @param int $eventDistanceMeters picks the right course when the page has several
     *
     * @throws \Cadence\RaceCatalog\Domain\Exception\LinkRejected
     */
    public function read(string $url, int $eventDistanceMeters): LinkedTrack;
}
