<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Application\Port\AthleteRuns;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\Participation;
use Cadence\RaceCatalog\Domain\Port\ParticipationRepository;
use Cadence\RaceCatalog\Domain\Port\RaceFollowRepository;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\Port\RaceTrackRepository;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\RaceCatalog\Infrastructure\Provider\TrainingRaceTargets;
use Cadence\RaceCatalog\Infrastructure\Read\RaceView;
use Cadence\Shared\Application\TenantContext;
use Cadence\Shared\Clock\Clock;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** GET /races/{raceId}/{date} — one edition of a race. */
final class ShowRaceController
{
    public function __construct(
        private readonly RaceRepository $races,
        private readonly RaceTrackRepository $tracks,
        private readonly ParticipationRepository $participations,
        private readonly AthleteRuns $athleteRuns,
        private readonly TrainingRaceTargets $targets,
        private readonly TenantContext $tenant,
        private readonly Clock $clock,
        private readonly RaceFollowRepository $follows,
    ) {
    }

    public function __invoke(Request $request, string $raceId, string $date): Response
    {
        $race = $this->races->ofId(RaceId::fromString($raceId));
        $edition = $race === null ? null : array_values(array_filter($race->editions(), static fn (Edition $e): bool => $e->date === $date))[0] ?? null;
        abort_if($race === null || $edition === null, 404);
        $tenant = $this->tenant->current();
        $today = $this->clock->now()->format('Y-m-d');

        $runs = [];
        foreach ($this->participations->ofRace($tenant, $raceId) as $p) {
            $run = $this->athleteRuns->ofId($tenant, $p->activityId);
            if ($run !== null) { // the run was deleted: the participation goes quiet
                $runs[$p->editionDate] = ['participation' => $p, 'run' => $run];
            }
        }
        $candidates = $edition->isPastOn($today) && ! isset($runs[$date]) ? $this->athleteRuns->around($tenant, $date, Participation::MAX_DAYS_FROM_RACE) : [];

        return Inertia::render('Races/Show', [
            'race' => [
                ...RaceView::detail(
                    $race,
                    $edition,
                    $today,
                    $this->targets->forTenant($tenant),
                    $this->tracks->ofEdition($raceId, $date),
                    ShowSourcesController::isAdmin($request),
                    $runs,
                    $candidates,
                ),
                'followed' => $this->follows->of($tenant, $raceId, $date) !== null,
            ],
            'today' => $this->clock->now()->format('Y-m-d'),
        ]);
    }
}
