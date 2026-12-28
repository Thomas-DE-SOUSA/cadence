<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure\Http\Controller;

use Cadence\Shared\Application\TenantContext;
use Cadence\Training\Domain\Port\TrainingProgramRepository;
use Cadence\Training\Domain\ValueObject\ProgramId;
use Cadence\Training\Infrastructure\Read\RacePlanReader;
use Inertia\Inertia;
use Inertia\Response;

/** GET /program/{id}/race-plan — "Plan de course". */
final class ShowRacePlanController
{
    public function __construct(
        private readonly TrainingProgramRepository $programs,
        private readonly RacePlanReader $reader,
        private readonly TenantContext $tenantContext,
    ) {
    }

    public function __invoke(string $id): Response
    {
        $tenant = $this->tenantContext->current();
        $program = $this->programs->ofId(ProgramId::fromString($id), $tenant);
        abort_unless($program !== null, 404);

        return Inertia::render('RacePlan', [
            'programId' => $id,
            'programName' => $program->toSnapshot()['name'],
            'plan' => $this->reader->plan($program, $tenant),
        ]);
    }
}
