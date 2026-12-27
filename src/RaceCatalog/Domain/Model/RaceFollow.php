<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Model;

use Cadence\RaceCatalog\Domain\Enum\AlertKind;
use Cadence\RaceCatalog\Domain\Enum\RegistrationStatus;
use Cadence\RaceCatalog\Domain\Exception\FollowRejected;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\Shared\Domain\TenantId;
use DateTimeImmutable;

/**
 * "Suivre": the athlete watches an upcoming edition. Each day the follow compares
 * the edition's registration with what it last saw, and says when to alert:
 * registration opened, registration closed (full or ended), the race is three weeks away.
 *
 * @phpstan-type RaceFollowSnapshot array{id: string, tenant_id: string, race_id: string, edition_date: string, last_status: string, reminded: bool, followed_at: string}
 */
final class RaceFollow
{
    public const REMIND_DAYS = 21;

    private function __construct(
        public readonly string $id,
        public readonly TenantId $tenant,
        public readonly string $raceId,
        public readonly string $editionDate,
        private RegistrationStatus $lastStatus,
        private bool $reminded,
        public readonly DateTimeImmutable $followedAt,
    ) {
    }

    public static function start(string $id, TenantId $tenant, string $raceId, Edition $edition, DateTimeImmutable $now): self
    {
        $today = $now->format('Y-m-d');
        if ($edition->isPastOn($today)) {
            throw FollowRejected::because(RaceCatalogErrorCode::EDITION_PAST, "The {$edition->date} edition is over.");
        }

        // Following a race already close by needs no "three weeks to go" reminder.
        return new self($id, $tenant, $raceId, $edition->date, $edition->registration, self::daysTo($edition->date, $today) <= self::REMIND_DAYS, $now);
    }

    /**
     * The alerts this edition calls for today, remembering what was seen. An UNKNOWN
     * status (a source that did not say this time) changes nothing.
     *
     * @return list<AlertKind>
     */
    public function watch(Edition $edition, string $today): array
    {
        $alerts = [];
        $now = $edition->registration;
        if ($now !== RegistrationStatus::UNKNOWN) {
            if ($now === RegistrationStatus::OPEN && $this->lastStatus !== RegistrationStatus::OPEN) {
                $alerts[] = AlertKind::REGISTRATION_OPENED;
            }
            if (in_array($now, [RegistrationStatus::FULL, RegistrationStatus::CLOSED], true) && $this->lastStatus === RegistrationStatus::OPEN) {
                $alerts[] = AlertKind::REGISTRATION_CLOSED;
            }
            $this->lastStatus = $now;
        }

        $days = self::daysTo($edition->date, $today);
        if (! $this->reminded && $days >= 0 && $days <= self::REMIND_DAYS) {
            $this->reminded = true;
            $alerts[] = AlertKind::RACE_SOON;
        }

        return $alerts;
    }

    /** @return RaceFollowSnapshot */
    public function toSnapshot(): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant->value,
            'race_id' => $this->raceId,
            'edition_date' => $this->editionDate,
            'last_status' => $this->lastStatus->value,
            'reminded' => $this->reminded,
            'followed_at' => $this->followedAt->format(DATE_ATOM),
        ];
    }

    /** @param RaceFollowSnapshot $s */
    public static function fromSnapshot(array $s): self
    {
        return new self($s['id'], TenantId::fromString($s['tenant_id']), $s['race_id'], $s['edition_date'], RegistrationStatus::from($s['last_status']), $s['reminded'], new DateTimeImmutable($s['followed_at']));
    }

    private static function daysTo(string $date, string $today): int
    {
        return (int) round(((new DateTimeImmutable($date))->getTimestamp() - (new DateTimeImmutable($today))->getTimestamp()) / 86_400);
    }
}
