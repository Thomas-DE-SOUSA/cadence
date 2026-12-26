<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Application\UseCase\AttachTrack\AttachTrackInput;
use Cadence\RaceCatalog\Application\UseCase\AttachTrack\AttachTrackUseCase;
use Cadence\RaceCatalog\Domain\Exception\TrackRejected;
use Cadence\RaceCatalog\Infrastructure\Geo\GpxRoute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** POST /races/{raceId}/{date}/tracks — "Ajouter le tracé" (catalogue admins only: the catalogue is shared). */
final class AttachTrackController
{
    public function __construct(private readonly AttachTrackUseCase $attach)
    {
    }

    public function __invoke(Request $request, string $raceId, string $date): RedirectResponse
    {
        abort_unless(ShowSourcesController::isAdmin($request), 403);
        $request->validate([
            'event' => ['required', 'integer', 'min:1'],
            'gpx' => ['required', 'file', 'max:10240'],
        ]);
        /** @var UploadedFile $file */
        $file = $request->file('gpx');
        $route = GpxRoute::points((string) $file->get());
        if ($route === []) {
            return back()->withErrors(['gpx' => 'Ce fichier ne contient pas de tracé GPX.']);
        }

        try {
            $track = $this->attach->execute(new AttachTrackInput($raceId, $date, $request->integer('event'), $route));
        } catch (TrackRejected $e) {
            return back()->withErrors(['gpx' => $e->getMessage()]);
        }

        return back()->with('status', $track->elevationGainMeters === null
            ? 'Tracé ajouté (altitudes introuvables : pas de D+).'
            : "Tracé ajouté : {$track->elevationGainMeters} m D+.");
    }
}
