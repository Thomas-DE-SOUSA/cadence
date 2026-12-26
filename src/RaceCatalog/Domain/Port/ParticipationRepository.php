<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Port;

use Cadence\RaceCatalog\Domain\Model\Participation;
use Cadence\Shared\Domain\TenantId;

/** The athlete's participations — always read and written for one tenant. */
interface ParticipationRepository
{
    /** Saves it, replacing the athlete's participation in the same edition. */
    public function save(Participation $participation): void;

    /** An edition's date was corrected: every athlete's participation follows (catalogue-wide). */
    public function moveEdition(string $raceId, string $fromDate, string $toDate): void;

    public function remove(TenantId $tenant, string $raceId, string $editionDate): void;

    /** @return list<Participation> the athlete's participations in every edition of a race */
    public function ofRace(TenantId $tenant, string $raceId): array;

    /**
     * @param list<string> $raceIds
     *
     * @return list<array{race_id: string, edition_date: string}>
     */
    public function editionsRun(TenantId $tenant, array $raceIds): array;
}
