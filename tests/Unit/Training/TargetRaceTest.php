<?php

declare(strict_types=1);

use Cadence\Shared\Domain\TenantId;
use Cadence\Training\Domain\Enum\ProgramPriority;
use Cadence\Training\Domain\Event\ProgramRaceTargeted;
use Cadence\Training\Domain\Exception\InvalidProgram;
use Cadence\Training\Domain\Model\TrainingProgram;
use Cadence\Training\Domain\ValueObject\ProgramId;

function programToTarget(): TrainingProgram
{
    $p = TrainingProgram::create(ProgramId::fromString('01a2b440-a0aa-7279-93eb-395fad63cbb2'), TenantId::fromString('tenant-a'), 'Prépa', 'Finir', '', null, '2027-01-04', null, ProgramPriority::A, [], new DateTimeImmutable('2026-12-27'));
    $p->releaseEvents();

    return $p;
}

describe('Rule: a program can be pointed at a race and one of its events', function (): void {
    it('records the race, the event and a ProgramRaceTargeted event', function (): void {
        $p = programToTarget();
        $p->targetRace('Trail des Crêtes', '2027-04-11', 25000, new DateTimeImmutable('2026-12-28'));

        expect($p->toSnapshot())->toMatchArray(['target_race_name' => 'Trail des Crêtes', 'target_race_date' => '2027-04-11', 'target_race_event_meters' => 25000, 'version' => 2])
            ->and($p->releaseEvents())->sequence(fn ($e) => $e->toBeInstanceOf(ProgramRaceTargeted::class));
    });

    it('moves the end of a program that ended on its race day, and leaves a chosen end alone', function (): void {
        $onRaceDay = TrainingProgram::create(ProgramId::fromString('01a2b440-a0aa-7279-93eb-395fad63cbb3'), TenantId::fromString('tenant-a'), 'P', 'G', 'Apollo', '2027-03-13', '2027-01-04', '2027-03-13', ProgramPriority::A, [], new DateTimeImmutable());
        $onRaceDay->targetRace('Lorette', '2027-03-21', 21000, new DateTimeImmutable());
        $ownEnd = TrainingProgram::create(ProgramId::fromString('01a2b440-a0aa-7279-93eb-395fad63cbb4'), TenantId::fromString('tenant-a'), 'P', 'G', 'Apollo', '2027-03-13', '2027-01-04', '2027-02-28', ProgramPriority::A, [], new DateTimeImmutable());
        $ownEnd->targetRace('Lorette', '2027-03-21', 21000, new DateTimeImmutable());

        expect($onRaceDay->toSnapshot()['end_date'])->toBe('2027-03-21')
            ->and($ownEnd->toSnapshot()['end_date'])->toBe('2027-02-28')
            ->and(tap(programToTarget(), fn ($p) => $p->targetRace('Lorette', '2027-03-21', null, new DateTimeImmutable()))->toSnapshot()['end_date'])->toBe('2027-03-21');
    });

    it('does nothing when the same race and event are chosen again', function (): void {
        $p = programToTarget();
        $p->targetRace('Trail des Crêtes', '2027-04-11', 25000, new DateTimeImmutable('2026-12-28'));
        $p->releaseEvents();
        $p->targetRace('Trail des Crêtes', '2027-04-11', 25000, new DateTimeImmutable('2026-12-29'));

        expect($p->releaseEvents())->toBe([])->and($p->version())->toBe(2);
    });

    it('refuses a race without a name or a proper date', function (string $name, string $date): void {
        expect(fn () => programToTarget()->targetRace($name, $date, null, new DateTimeImmutable()))->toThrow(InvalidProgram::class);
    })->with([['', '2027-04-11'], ['Trail', '11/04/2027'], ['Trail', '2027-02-30x']]);
});
