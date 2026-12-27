<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Application\UseCase\AttachTrack\AttachTrackFromLinkUseCase;
use Cadence\RaceCatalog\Domain\Exception\LinkRejected;
use Cadence\RaceCatalog\Domain\Exception\TrackRejected;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** POST /races/{raceId}/{date}/tracks/link — "Tracé depuis un lien" (catalogue admins only). */
final class AttachTrackFromLinkController
{
    private const MESSAGES = [
        'RACE_CATALOG_LINK_INVALID' => 'Ce lien n\'est pas une adresse web.',
        'RACE_CATALOG_PAGE_FORBIDDEN' => 'Ce site ne permet pas de lire ses pages automatiquement.',
        'RACE_CATALOG_PAGE_UNREADABLE' => 'La page ne répond pas.',
        'RACE_CATALOG_NO_TRACK_ON_PAGE' => 'Pas de parcours de cette distance sur cette page. Colle le lien du parcours lui-même, ou d\'un fichier .gpx.',
        'RACE_CATALOG_TRACK_NEEDS_ACCOUNT' => 'Ce parcours Tracedetrail n\'est téléchargeable qu\'avec un compte : télécharge le GPX et ajoute-le avec « Ajouter le tracé GPX ».',
    ];

    public function __construct(private readonly AttachTrackFromLinkUseCase $attach)
    {
    }

    public function __invoke(Request $request, string $raceId, string $date): RedirectResponse
    {
        abort_unless(ShowSourcesController::isAdmin($request), 403);
        $request->validate([
            'event' => ['required', 'integer', 'min:1'],
            'url' => ['required', 'string', 'max:500'],
        ]);

        try {
            $track = $this->attach->execute($raceId, $date, $request->integer('event'), (string) $request->input('url'));
        } catch (LinkRejected $e) {
            return back()->withErrors(['url' => self::MESSAGES[$e->code()] ?? $e->getMessage()]);
        } catch (TrackRejected $e) {
            return back()->withErrors(['url' => $e->getMessage()]);
        }

        return back()->with('status', $track->elevationGainMeters === null
            ? "Tracé ajouté depuis {$track->sourceName} (altitudes introuvables : pas de D+)."
            : "Tracé ajouté depuis {$track->sourceName} : {$track->elevationGainMeters} m D+.");
    }
}
