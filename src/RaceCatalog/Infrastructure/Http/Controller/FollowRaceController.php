<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Application\UseCase\FollowRace\FollowRaceUseCase;
use Cadence\RaceCatalog\Domain\Exception\FollowRejected;
use Cadence\RaceCatalog\Domain\Port\RaceAlertRepository;
use Cadence\Shared\Application\TenantContext;
use Cadence\Shared\Clock\Clock;
use Illuminate\Http\RedirectResponse;

/** POST|DELETE /races/{raceId}/{date}/follow — "Suivre" a race; POST /races/alerts/{id}/read — an alert seen. */
final class FollowRaceController
{
    public function __construct(
        private readonly FollowRaceUseCase $follows,
        private readonly RaceAlertRepository $alerts,
        private readonly TenantContext $tenant,
        private readonly Clock $clock,
    ) {
    }

    public function follow(string $raceId, string $date): RedirectResponse
    {
        try {
            $this->follows->follow($this->tenant->current(), $raceId, $date);
        } catch (FollowRejected $e) {
            return back()->withErrors(['follow' => $e->getMessage()]);
        }

        return back()->with('status', 'Course suivie : tu seras prévenu à l\'ouverture des inscriptions et trois semaines avant.');
    }

    public function unfollow(string $raceId, string $date): RedirectResponse
    {
        $this->follows->unfollow($this->tenant->current(), $raceId, $date);

        return back()->with('status', 'Tu ne suis plus cette course.');
    }

    public function read(string $alertId): RedirectResponse
    {
        $this->alerts->markRead($this->tenant->current(), $alertId, $this->clock->now());

        return back();
    }
}
