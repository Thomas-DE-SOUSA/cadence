<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Application\Port\SyncRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** POST /races/sync — "Synchroniser maintenant" (catalogue admins only); the scheduler runs it within a minute. */
final class RequestSyncController
{
    public function __construct(private readonly SyncRequests $requests)
    {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless(ShowSourcesController::isAdmin($request), 403);
        $this->requests->request();

        return back()->with('status', 'Synchro demandée : elle démarre dans la minute.');
    }
}
