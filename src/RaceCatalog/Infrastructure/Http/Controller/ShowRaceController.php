<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\RaceCatalog\Infrastructure\Provider\TrainingRaceTargets;
use Cadence\RaceCatalog\Infrastructure\Read\RaceView;
use Cadence\Shared\Application\TenantContext;
use Cadence\Shared\Clock\Clock;
use Inertia\Inertia;
use Inertia\Response;

/** GET /races/{raceId}/{date} — one edition of a race. */
final class ShowRaceController
{
    public function __construct(
        private readonly RaceRepository $races,
        private readonly TrainingRaceTargets $targets,
        private readonly TenantContext $tenant,
        private readonly Clock $clock,
    ) {
    }

    public function __invoke(string $raceId, string $date): Response
    {
        $race = $this->races->ofId(RaceId::fromString($raceId));
        $edition = $race === null ? null : array_values(array_filter($race->editions(), static fn (Edition $e): bool => $e->date === $date))[0] ?? null;
        abort_if($race === null || $edition === null, 404);

        return Inertia::render('Races/Show', [
            'race' => RaceView::detail($race, $edition, $this->clock->now()->format('Y-m-d'), $this->targets->forTenant($this->tenant->current())),
            'today' => $this->clock->now()->format('Y-m-d'),
        ]);
    }
}
