<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Domain\Enum\AlertKind;
use Cadence\RaceCatalog\Domain\Enum\RegistrationStatus;
use Cadence\RaceCatalog\Domain\Exception\FollowRejected;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\RaceFollow;
use Cadence\Shared\Domain\TenantId;

function edition(RegistrationStatus $status, string $date = '2027-04-11'): Edition
{
    return Edition::create($date, $status, null, null, []);
}

function followFrom(RegistrationStatus $status, string $today = '2027-01-10'): RaceFollow
{
    return RaceFollow::start('f-1', TenantId::fromString('tenant-a'), 'race-1', edition($status), new DateTimeImmutable($today));
}

describe('Rule: a followed race alerts when registration opens or closes, and three weeks before', function (): void {
    it('alerts once when registration opens', function (): void {
        $f = followFrom(RegistrationStatus::NOT_YET_OPEN);

        expect($f->watch(edition(RegistrationStatus::NOT_YET_OPEN), '2027-01-11'))->toBe([])
            ->and($f->watch(edition(RegistrationStatus::OPEN), '2027-01-12'))->toBe([AlertKind::REGISTRATION_OPENED])
            ->and($f->watch(edition(RegistrationStatus::OPEN), '2027-01-13'))->toBe([]);
    });

    it('says nothing when it was already open on following, then alerts when full or closed', function (): void {
        $f = followFrom(RegistrationStatus::OPEN);

        expect($f->watch(edition(RegistrationStatus::OPEN), '2027-01-11'))->toBe([])
            ->and($f->watch(edition(RegistrationStatus::FULL), '2027-02-01'))->toBe([AlertKind::REGISTRATION_CLOSED])
            ->and($f->watch(edition(RegistrationStatus::CLOSED), '2027-02-02'))->toBe([]);
    });

    it('ignores a source that briefly does not say (UNKNOWN)', function (): void {
        $f = followFrom(RegistrationStatus::OPEN);

        expect($f->watch(edition(RegistrationStatus::UNKNOWN), '2027-01-11'))->toBe([])
            ->and($f->watch(edition(RegistrationStatus::OPEN), '2027-01-12'))->toBe([]);
    });

    it('reminds once, three weeks before the race', function (): void {
        $f = followFrom(RegistrationStatus::OPEN);

        expect($f->watch(edition(RegistrationStatus::OPEN), '2027-03-20'))->toBe([])
            ->and($f->watch(edition(RegistrationStatus::OPEN), '2027-03-21'))->toBe([AlertKind::RACE_SOON])
            ->and($f->watch(edition(RegistrationStatus::OPEN), '2027-03-22'))->toBe([]);
    });

    it('does not remind a race followed when already close', function (): void {
        $f = followFrom(RegistrationStatus::OPEN, '2027-04-01');

        expect($f->watch(edition(RegistrationStatus::OPEN), '2027-04-02'))->toBe([]);
    });

    it('refuses to follow an edition that is over', function (): void {
        expect(fn () => followFrom(RegistrationStatus::CLOSED, '2027-04-12'))->toThrow(FollowRejected::class);
    });
});
