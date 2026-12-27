<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\WatchFollowedRaces;

use Cadence\RaceCatalog\Domain\Model\RaceAlert;
use Cadence\RaceCatalog\Domain\Port\RaceAlertRepository;
use Cadence\RaceCatalog\Domain\Port\RaceFollowRepository;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\Shared\Clock\Clock;
use Cadence\Shared\Identifier\IdGenerator;

/**
 * After each sync: every follow looks at its edition as the catalogue now knows it
 * and raises its alerts. A follow whose edition is over or gone is dropped.
 */
final readonly class WatchFollowedRacesUseCase
{
    public function __construct(
        private RaceFollowRepository $follows,
        private RaceRepository $races,
        private RaceAlertRepository $alerts,
        private IdGenerator $ids,
        private Clock $clock,
    ) {
    }

    /** @return int the alerts raised */
    public function execute(): int
    {
        $now = $this->clock->now();
        $today = $now->format('Y-m-d');
        $raised = 0;
        foreach ($this->follows->all() as $follow) {
            $edition = null;
            foreach ($this->races->ofId(RaceId::fromString($follow->raceId))?->editions() ?? [] as $e) {
                if ($e->date === $follow->editionDate) {
                    $edition = $e;
                }
            }
            if ($edition === null || $edition->isPastOn($today)) {
                $this->follows->remove($follow->tenant, $follow->raceId, $follow->editionDate);
                continue;
            }

            foreach ($follow->watch($edition, $today) as $kind) {
                $this->alerts->add(RaceAlert::raise($this->ids->generate(), $follow, $kind, $now));
                ++$raised;
            }
            $this->follows->save($follow);
        }

        return $raised;
    }
}
