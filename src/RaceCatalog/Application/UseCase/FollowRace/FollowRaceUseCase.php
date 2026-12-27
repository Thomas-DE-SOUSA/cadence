<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\FollowRace;

use Cadence\RaceCatalog\Domain\Exception\FollowRejected;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\RaceFollow;
use Cadence\RaceCatalog\Domain\Port\RaceFollowRepository;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\Shared\Clock\Clock;
use Cadence\Shared\Domain\TenantId;
use Cadence\Shared\Identifier\IdGenerator;

/** "Suivre" / "Ne plus suivre" an upcoming edition. */
final readonly class FollowRaceUseCase
{
    public function __construct(
        private RaceRepository $races,
        private RaceFollowRepository $follows,
        private IdGenerator $ids,
        private Clock $clock,
    ) {
    }

    public function follow(TenantId $tenant, string $raceId, string $editionDate): void
    {
        if ($this->follows->of($tenant, $raceId, $editionDate) !== null) {
            return;
        }
        $race = $this->races->ofId(RaceId::fromString($raceId));
        $edition = null;
        foreach ($race?->editions() ?? [] as $e) {
            if ($e->date === $editionDate) {
                $edition = $e;
            }
        }
        if (! $edition instanceof Edition) {
            throw FollowRejected::because(RaceCatalogErrorCode::RACE_NOT_FOUND, "No {$editionDate} edition of race {$raceId}.");
        }

        $this->follows->save(RaceFollow::start($this->ids->generate(), $tenant, $raceId, $edition, $this->clock->now()));
    }

    public function unfollow(TenantId $tenant, string $raceId, string $editionDate): void
    {
        $this->follows->remove($tenant, $raceId, $editionDate);
    }
}
