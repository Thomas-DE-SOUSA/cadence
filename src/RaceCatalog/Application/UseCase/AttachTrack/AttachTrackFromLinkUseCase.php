<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\AttachTrack;

use Cadence\RaceCatalog\Application\Port\TrackLinkReader;
use Cadence\RaceCatalog\Domain\Model\RaceTrack;

/** "Tracé depuis un lien": the event's GPX fetched from a link, credited to its source. */
final readonly class AttachTrackFromLinkUseCase
{
    public function __construct(private TrackLinkReader $links, private AttachTrackUseCase $attach)
    {
    }

    public function execute(string $raceId, string $editionDate, int $eventDistanceMeters, string $url): RaceTrack
    {
        $track = $this->links->read(trim($url), $eventDistanceMeters);

        return $this->attach->execute(new AttachTrackInput($raceId, $editionDate, $eventDistanceMeters, $track->route, $track->sourceName, $track->sourceUrl));
    }
}
