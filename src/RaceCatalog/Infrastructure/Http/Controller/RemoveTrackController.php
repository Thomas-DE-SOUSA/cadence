<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Application\UseCase\RemoveTrack\RemoveTrackUseCase;
use Cadence\RaceCatalog\Domain\Exception\TrackRejected;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** DELETE /races/{raceId}/{date}/tracks/{event} — catalogue admins only. */
final class RemoveTrackController
{
    public function __construct(private readonly RemoveTrackUseCase $remove)
    {
    }

    public function __invoke(Request $request, string $raceId, string $date, int $event): RedirectResponse
    {
        abort_unless(ShowSourcesController::isAdmin($request), 403);
        try {
            $this->remove->execute($raceId, $date, $event);
        } catch (TrackRejected) {
            abort(404);
        }

        return back()->with('status', 'Tracé supprimé.');
    }
}
