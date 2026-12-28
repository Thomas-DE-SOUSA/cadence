<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure\Http\Controller;

use Cadence\Shared\Domain\TenantId;
use Cadence\Training\Domain\Port\RaceCourseProvider;
use Cadence\Training\Domain\Service\CourseReading;
use Cadence\Coaching\Application\FitnessAssessmentService;
use Cadence\Coaching\Infrastructure\Read\AthleteBrief;
use Cadence\Shared\Application\ExecutionContext;
use Cadence\Shared\Application\TenantContext;
use Cadence\Shared\Clock\Clock;
use Cadence\Training\Application\UseCase\RegenerateCycle\RegenerateCycleUseCase;
use Cadence\Training\Domain\Exception\CycleNotFound;
use Cadence\Training\Infrastructure\Http\Request\RegenerateCycleRequest;
use Illuminate\Http\RedirectResponse;
use Throwable;

final class RegenerateCycleController
{
    public function __construct(
        private readonly RegenerateCycleUseCase $useCase,
        private readonly FitnessAssessmentService $fitness,
        private readonly TenantContext $tenantContext,
        private readonly Clock $clock,
        private readonly RaceCourseProvider $courses,
    ) {
    }

    public function __invoke(RegenerateCycleRequest $request, string $id, string $cycleId): RedirectResponse
    {
        set_time_limit(300); // the AI writes the whole cycle: up to a few minutes

        $tenant = $this->tenantContext->current();
        $state = AthleteBrief::build($tenant->value, $this->fitness->forTenant($tenant), $this->clock->now()->format('Y-m-d'));

        try {
            $this->useCase->execute(
                $request->toInput($id, $cycleId, $this->fitness->pacesSummaryFor($tenant), $state, $this->courseBrief($id, $tenant)),
                new ExecutionContext($tenant),
            );
        } catch (CycleNotFound) {
            abort(404);
        } catch (Throwable $e) {
            return back()->withErrors(['ressenti' => $e->getMessage()]);
        }

        return redirect()->route('programs.show', $id)->with('status', 'Cycle refait par l\'IA.');
    }

    /** The target race's course, for the planner (empty when the race is not catalogued). */
    private function courseBrief(string $programId, TenantId $tenant): string
    {
        $course = $this->courses->forProgram($programId, $tenant);

        return $course !== null ? CourseReading::brief($course) : '';
    }
}
