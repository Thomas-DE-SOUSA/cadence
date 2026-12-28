<?php

declare(strict_types=1);

namespace Cadence\Training\Domain\Model;

use Cadence\Shared\Domain\AggregateRoot;
use Cadence\Shared\Domain\TenantId;
use Cadence\Training\Domain\Enum\ProgramPriority;
use Cadence\Training\Domain\Enum\ProgramStatus;
use Cadence\Training\Domain\Event\ActivityAssignedToProgram;
use Cadence\Training\Domain\Event\ActivityUnassignedFromProgram;
use Cadence\Training\Domain\Event\ProgramCreated;
use Cadence\Training\Domain\Event\ProgramObjectivesRevised;
use Cadence\Training\Domain\Event\ProgramRacePlanRevised;
use Cadence\Training\Domain\Event\ProgramRaceTargeted;
use Cadence\Training\Domain\Exception\InvalidProgram;
use Cadence\Training\Domain\Exception\ProgramErrorCode;
use Cadence\Training\Domain\Enum\ObjectiveType;
use Cadence\Training\Domain\ValueObject\ProgramId;
use Cadence\Training\Domain\ValueObject\RacePlanSettings;
use DateTimeImmutable;

/**
 * @phpstan-import-type ObjectiveSnapshot from Objective
 * @phpstan-import-type RacePlanSnapshot from RacePlanSettings
 *
 * @phpstan-type ProgramSnapshot array{id:string,tenant_id:string,name:string,goal:string,target_race_name:string,target_race_date:string|null,target_race_event_meters?:int|null,start_date:string,end_date:string|null,priority:string,status:string,plan_key:string|null,objectives:list<ObjectiveSnapshot>,assigned_activity_ids:list<string>,version:int,race_plan?:RacePlanSnapshot|null}
 */
final class TrainingProgram extends AggregateRoot
{
    /**
     * @param list<Objective> $objectives
     * @param list<string> $assignedActivityIds
     */
    private function __construct(
        private readonly ProgramId $id,
        private readonly TenantId $tenant,
        private readonly string $name,
        private readonly string $goal,
        private string $targetRaceName,
        private ?string $targetRaceDate,
        private readonly string $startDate,
        private ?string $endDate,
        private readonly ProgramPriority $priority,
        private ProgramStatus $status,
        private readonly ?string $planKey,
        private array $objectives,
        private array $assignedActivityIds,
        private int $version,
        /** The distance of the chosen event of the target race (catalogued races have several). */
        private ?int $targetRaceEventMeters = null,
        private ?RacePlanSettings $racePlan = null,
    ) {
    }

    /**
     * @param list<Objective> $objectives
     */
    public static function create(
        ProgramId $id,
        TenantId $tenant,
        string $name,
        string $goal,
        string $targetRaceName,
        ?string $targetRaceDate,
        string $startDate,
        ?string $endDate,
        ProgramPriority $priority,
        array $objectives,
        DateTimeImmutable $recordedAt,
        ?string $planKey = null,
        ?int $targetRaceEventMeters = null,
    ): self {
        if (trim($name) === '') {
            throw new InvalidProgram(ProgramErrorCode::NAME_REQUIRED, 'A program needs a name.');
        }

        $program = new self(
            $id, $tenant, $name, $goal, $targetRaceName, $targetRaceDate, $startDate, $endDate,
            $priority, ProgramStatus::PLANNED, $planKey, $objectives, [], version: 1,
            targetRaceEventMeters: $targetRaceEventMeters !== null && $targetRaceEventMeters > 0 ? $targetRaceEventMeters : null,
        );

        $program->recordEvent(new ProgramCreated($id->value, $recordedAt, $tenant->value, $name));

        return $program;
    }

    public function assignActivity(string $activityId, DateTimeImmutable $recordedAt): void
    {
        if (in_array($activityId, $this->assignedActivityIds, true)) {
            return;
        }

        $this->assignedActivityIds[] = $activityId;
        $this->version++;
        $this->recordEvent(new ActivityAssignedToProgram($this->id->value, $recordedAt, $this->tenant->value, $activityId));
    }

    public function unassignActivity(string $activityId, DateTimeImmutable $recordedAt): void
    {
        if (! in_array($activityId, $this->assignedActivityIds, true)) {
            return;
        }

        $this->assignedActivityIds = array_values(
            array_filter($this->assignedActivityIds, static fn (string $a): bool => $a !== $activityId),
        );
        $this->version++;
        $this->recordEvent(new ActivityUnassignedFromProgram($this->id->value, $recordedAt, $this->tenant->value, $activityId));
    }

    /** Points the program at a race (and one of its events): the plan then prepares for that course. */
    public function targetRace(string $raceName, string $raceDate, ?int $eventMeters, DateTimeImmutable $recordedAt): void
    {
        if (trim($raceName) === '' || DateTimeImmutable::createFromFormat('!Y-m-d', $raceDate) === false) {
            throw new InvalidProgram(ProgramErrorCode::RACE_INVALID, 'A target race needs a name and a Y-m-d date.');
        }
        $eventMeters = $eventMeters !== null && $eventMeters > 0 ? $eventMeters : null;
        if ($this->targetRaceName === trim($raceName) && $this->targetRaceDate === $raceDate && $this->targetRaceEventMeters === $eventMeters) {
            return;
        }

        // A program that ended on its race day keeps doing so.
        if ($this->endDate === null || ($this->targetRaceDate !== null && substr($this->endDate, 0, 10) === substr($this->targetRaceDate, 0, 10))) {
            $this->endDate = $raceDate;
        }
        $this->targetRaceName = trim($raceName);
        $this->targetRaceDate = $raceDate;
        $this->targetRaceEventMeters = $eventMeters;
        $this->version++;
        $this->recordEvent(new ProgramRaceTargeted($this->id->value, $recordedAt, $this->tenant->value, $this->targetRaceName, $raceDate, $eventMeters));
    }

    /**
     * "Modifier les objectifs": replaces the program's measurable targets.
     *
     * @param list<Objective> $objectives
     */
    public function reviseObjectives(array $objectives, DateTimeImmutable $recordedAt): void
    {
        foreach ($objectives as $objective) {
            if (trim($objective->label) === '') {
                throw new InvalidProgram(ProgramErrorCode::OBJECTIVE_INVALID, 'Every objective needs a label.');
            }
        }
        $this->objectives = $objectives;
        $this->version++;
        $this->recordEvent(new ProgramObjectivesRevised($this->id->value, $recordedAt, $this->tenant->value, count($objectives)));
    }

    /**
     * "Plan de course" saved: how the race is to be run, and its target time —
     * which is the race-time objective's, so the objective follows.
     */
    public function reviseRacePlan(RacePlanSettings $plan, int $targetSeconds, DateTimeImmutable $recordedAt): void
    {
        $index = $this->raceTimeObjectiveIndex();
        if ($index === null) {
            throw new InvalidProgram(ProgramErrorCode::RACE_PLAN_INVALID, 'A race plan needs a race-time objective with a distance and a time.');
        }
        if ($targetSeconds < 600 || $targetSeconds > 7 * 86400) {
            throw new InvalidProgram(ProgramErrorCode::RACE_PLAN_INVALID, 'The target time is out of range.');
        }
        $this->objectives = array_map(
            static fn (Objective $o, int $i): Objective => $i === $index
                ? new Objective($o->id, $o->type, $o->label, $o->targetDistanceMeters, $targetSeconds, $o->targetPaceSecondsPerKm, $o->targetCount)
                : $o,
            $this->objectives,
            array_keys($this->objectives),
        );
        $this->racePlan = $plan;
        $this->version++;
        $this->recordEvent(new ProgramRacePlanRevised($this->id->value, $recordedAt, $this->tenant->value, $targetSeconds));
    }

    /** The race-time objective the plan paces: the first with a distance and a time. */
    public function raceTimeObjective(): ?Objective
    {
        $index = $this->raceTimeObjectiveIndex();

        return $index === null ? null : $this->objectives[$index];
    }

    public function racePlan(): RacePlanSettings
    {
        return $this->racePlan ?? RacePlanSettings::default();
    }

    public function targetRaceDate(): ?string
    {
        return $this->targetRaceDate;
    }

    public function targetRaceName(): string
    {
        return $this->targetRaceName;
    }

    private function raceTimeObjectiveIndex(): ?int
    {
        foreach ($this->objectives as $i => $o) {
            if ($o->type === ObjectiveType::RACE_TIME && $o->targetDistanceMeters !== null && $o->targetSeconds !== null) {
                return $i;
            }
        }

        return null;
    }

    public function complete(): void
    {
        $this->status = ProgramStatus::COMPLETED;
        $this->version++;
    }

    public function id(): ProgramId
    {
        return $this->id;
    }

    public function planKey(): ?string
    {
        return $this->planKey;
    }

    public function startDate(): string
    {
        return $this->startDate;
    }

    public function tenant(): TenantId
    {
        return $this->tenant;
    }

    public function version(): int
    {
        return $this->version;
    }

    /** @return list<Objective> */
    public function objectives(): array
    {
        return $this->objectives;
    }

    /** @return list<string> */
    public function assignedActivityIds(): array
    {
        return $this->assignedActivityIds;
    }

    /** @return ProgramSnapshot */
    public function toSnapshot(): array
    {
        return [
            'id' => $this->id->value,
            'tenant_id' => $this->tenant->value,
            'name' => $this->name,
            'goal' => $this->goal,
            'target_race_name' => $this->targetRaceName,
            'target_race_date' => $this->targetRaceDate,
            'target_race_event_meters' => $this->targetRaceEventMeters,
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
            'priority' => $this->priority->value,
            'status' => $this->status->value,
            'plan_key' => $this->planKey,
            'objectives' => array_map(static fn (Objective $o): array => $o->toSnapshot(), $this->objectives),
            'assigned_activity_ids' => $this->assignedActivityIds,
            'version' => $this->version,
            'race_plan' => $this->racePlan?->toSnapshot(),
        ];
    }

    /** @param ProgramSnapshot $s */
    public static function fromSnapshot(array $s): self
    {
        return new self(
            ProgramId::fromString($s['id']),
            TenantId::fromString($s['tenant_id']),
            $s['name'],
            $s['goal'],
            $s['target_race_name'],
            $s['target_race_date'],
            $s['start_date'],
            $s['end_date'],
            ProgramPriority::from($s['priority']),
            ProgramStatus::from($s['status']),
            $s['plan_key'],
            array_map(static fn (array $row): Objective => Objective::fromSnapshot($row), $s['objectives']),
            $s['assigned_activity_ids'],
            $s['version'],
            $s['target_race_event_meters'] ?? null,
            isset($s['race_plan']) ? RacePlanSettings::fromSnapshot($s['race_plan']) : null,
        );
    }
}
