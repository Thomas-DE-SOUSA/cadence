<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure\Http\Controller;

use Cadence\Shared\Application\ExecutionContext;
use Cadence\Shared\Application\TenantContext;
use Cadence\Training\Application\UseCase\ReviseRacePlan\ReviseRacePlanUseCase;
use Cadence\Training\Domain\Exception\InvalidProgram;
use Cadence\Training\Domain\Exception\ProgramNotFound;
use Cadence\Training\Domain\ValueObject\RacePlanSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** PUT /program/{id}/race-plan — "Enregistrer le plan". */
final class ReviseRacePlanController
{
    public function __construct(private readonly ReviseRacePlanUseCase $useCase, private readonly TenantContext $tenantContext)
    {
    }

    public function __invoke(Request $request, string $id): RedirectResponse
    {
        $request->validate([
            'target_seconds' => ['required', 'integer', 'min:600', 'max:604800'],
            'locks' => ['present', 'array', 'max:300'],
            'locks.*' => ['integer', 'min:120', 'max:1200'],
            'markers' => ['present', 'array', 'max:30'],
            'markers.*.id' => ['required', 'string', 'max:40'],
            'markers.*.at_meters' => ['required', 'integer', 'min:1', 'max:1000000'],
            'markers.*.kind' => ['required', Rule::in(RacePlanSettings::MARKER_KINDS)],
            'markers.*.label' => ['required', 'string', 'max:80'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'mud' => ['required', 'integer', 'between:0,2'],
            'wind' => ['required', 'integer', 'between:0,1'],
            'gel_every_minutes' => ['required', 'integer', 'between:0,90'],
        ]);

        $locks = [];
        foreach ((array) $request->input('locks', []) as $from => $pace) {
            $locks[(int) $from] = (int) $pace;
        }
        /** @var list<array<string, mixed>> $rows */
        $rows = array_values((array) $request->input('markers', []));
        $markers = array_map(static fn (array $m): array => [
            'id' => (string) $m['id'],
            'at_meters' => (int) $m['at_meters'],
            'kind' => (string) $m['kind'],
            'label' => (string) $m['label'],
        ], $rows);
        $start = $request->input('start_time');

        try {
            $this->useCase->execute(
                $id,
                $request->integer('target_seconds'),
                $locks,
                $markers,
                is_string($start) && $start !== '' ? $start : null,
                $request->integer('mud'),
                $request->integer('wind'),
                $request->integer('gel_every_minutes'),
                new ExecutionContext($this->tenantContext->current()),
            );
        } catch (ProgramNotFound) {
            abort(404);
        } catch (InvalidProgram $e) {
            return back()->withErrors(['race_plan' => $e->getMessage()]);
        }

        return back()->with('status', 'Plan de course enregistré.');
    }
}
