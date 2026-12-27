<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Infrastructure\Read\RaceAlertsView;
use Cadence\RaceCatalog\Infrastructure\Read\SyncHealthView;
use Cadence\RaceCatalog\Application\UseCase\SearchRaces\RaceResult;
use Cadence\RaceCatalog\Application\UseCase\SearchRaces\SearchRacesUseCase;
use Cadence\RaceCatalog\Domain\Port\ParticipationRepository;
use Cadence\RaceCatalog\Domain\Port\RaceTrackRepository;
use Cadence\RaceCatalog\Infrastructure\Http\Request\SearchRacesRequest;
use Cadence\RaceCatalog\Infrastructure\Provider\TrainingRaceTargets;
use Cadence\RaceCatalog\Infrastructure\Read\RaceView;
use Cadence\Shared\Application\TenantContext;
use Cadence\Shared\Clock\Clock;
use Inertia\Inertia;
use Inertia\Response;

/** GET /races — the race search (list + map). No origin yet: the screen asks for a place. */
final class SearchRacesController
{
    public function __construct(
        private readonly SearchRacesUseCase $search,
        private readonly TrainingRaceTargets $targets,
        private readonly RaceTrackRepository $tracks,
        private readonly ParticipationRepository $participations,
        private readonly TenantContext $tenant,
        private readonly Clock $clock,
        private readonly SyncHealthView $health,
    ) {
    }

    public function __invoke(SearchRacesRequest $request): Response
    {
        $tenant = $this->tenant->current();
        $targets = $this->targets->forTenant($tenant);
        $results = $request->hasOrigin() ? $this->search->execute($request->toInput()) : [];
        $raceIds = array_values(array_unique(array_map(static fn (RaceResult $r): string => $r->raceId, $results)));
        $tracks = $this->tracks->summaries($raceIds);
        $ran = array_map(static fn (array $p): string => $p['race_id'].'|'.$p['edition_date'], $this->participations->editionsRun($tenant, $raceIds));
        $races = array_map(static fn (RaceResult $r): array => RaceView::summary($r, $targets, $tracks, in_array($r->raceId.'|'.$r->date, $ran, true)), $results);

        return Inertia::render('Races/Search', [
            'criteria' => $request->criteria(),
            'origin' => $request->hasOrigin() ? ['lat' => (float) $request->input('lat'), 'lon' => (float) $request->input('lon')] : null,
            'races' => $races,
            'today' => $this->clock->now()->format('Y-m-d'),
            'canAdd' => ShowSourcesController::isAdmin($request),
            'alerts' => RaceAlertsView::unread($tenant),
            // Admins see when a source stopped feeding the catalogue.
            'syncTroubles' => ShowSourcesController::isAdmin($request) ? array_map(static fn (array $h): array => ['name' => $h['name'], 'level' => $h['level'], 'problem' => $h['problems'][0] ?? ''], $this->health->troubles()) : [],
        ]);
    }
}
