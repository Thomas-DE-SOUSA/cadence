<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\RemoveTrack;

use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Exception\TrackRejected;
use Cadence\RaceCatalog\Domain\Model\RaceTrack;
use Cadence\RaceCatalog\Domain\Port\RaceTrackRepository;

/**
 * "Supprimer le tracé": removes the official track of one event of an edition
 * (a wrong GPX). The event's D+ goes back to what the sources say.
 */
final class RemoveTrackUseCase
{
    public function __construct(private readonly RaceTrackRepository $tracks)
    {
    }

    public function execute(string $raceId, string $editionDate, int $eventDistanceMeters): void
    {
        $track = array_values(array_filter($this->tracks->ofEdition($raceId, $editionDate), static fn (RaceTrack $t): bool => $t->isFor($eventDistanceMeters)))[0]
            ?? throw TrackRejected::because(RaceCatalogErrorCode::TRACK_NOT_FOUND, "No track for the {$eventDistanceMeters} m event on {$editionDate}.");
        $this->tracks->remove($track->id);
    }
}
