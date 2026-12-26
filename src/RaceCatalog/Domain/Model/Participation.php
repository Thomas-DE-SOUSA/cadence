<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Model;

use Cadence\RaceCatalog\Domain\Exception\ParticipationRejected;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\Shared\Domain\TenantId;
use DateTimeImmutable;

/**
 * "J'y ai participé": the athlete ran this event of a past edition, and this
 * run (an Activity of theirs) is the proof. One per athlete and edition.
 *
 * @phpstan-type ParticipationSnapshot array{id: string, tenant_id: string, race_id: string, edition_date: string, event_distance_meters: ?int, activity_id: string, recorded_at: string}
 */
final class Participation
{
    /** A run may be dated a little off the race day (timezone, watch clock, a race over midnight). */
    public const MAX_DAYS_FROM_RACE = 2;

    private function __construct(
        public readonly string $id,
        public readonly TenantId $tenant,
        public readonly string $raceId,
        public readonly string $editionDate,
        /** Null when the edition's events are not known (no distances in the sources). */
        public readonly ?int $eventDistanceMeters,
        public readonly string $activityId,
        public readonly DateTimeImmutable $recordedAt,
    ) {
    }

    /** @param string $runDate the run's day, Y-m-d */
    public static function record(string $id, TenantId $tenant, string $raceId, Edition $edition, ?RaceEvent $event, string $activityId, string $runDate, DateTimeImmutable $now): self
    {
        if (! $edition->isPastOn($now->format('Y-m-d'))) {
            throw ParticipationRejected::because(RaceCatalogErrorCode::EDITION_NOT_PAST, "The {$edition->date} edition has not been run yet.");
        }
        $days = abs((new DateTimeImmutable($runDate))->getTimestamp() - (new DateTimeImmutable($edition->date))->getTimestamp()) / 86_400;
        if ($days > self::MAX_DAYS_FROM_RACE) {
            throw ParticipationRejected::because(RaceCatalogErrorCode::ACTIVITY_DATE_MISMATCH, "A run of {$runDate} is not the race of {$edition->date}.");
        }

        return new self($id, $tenant, $raceId, $edition->date, $event?->distanceMeters, $activityId, $now);
    }

    /** @return ParticipationSnapshot */
    public function toSnapshot(): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant->value,
            'race_id' => $this->raceId,
            'edition_date' => $this->editionDate,
            'event_distance_meters' => $this->eventDistanceMeters,
            'activity_id' => $this->activityId,
            'recorded_at' => $this->recordedAt->format(DATE_ATOM),
        ];
    }

    /** @param ParticipationSnapshot $s */
    public static function fromSnapshot(array $s): self
    {
        return new self($s['id'], TenantId::fromString($s['tenant_id']), $s['race_id'], $s['edition_date'], $s['event_distance_meters'], $s['activity_id'], new DateTimeImmutable($s['recorded_at']));
    }
}
