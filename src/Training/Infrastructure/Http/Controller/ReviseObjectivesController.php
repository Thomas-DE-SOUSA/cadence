<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure\Http\Controller;

use Cadence\Shared\Application\ExecutionContext;
use Cadence\Shared\Application\TenantContext;
use Cadence\Training\Application\UseCase\CreateProgram\ObjectiveInput;
use Cadence\Training\Application\UseCase\ReviseObjectives\ReviseObjectivesUseCase;
use Cadence\Training\Domain\Enum\ObjectiveType;
use Cadence\Training\Domain\Exception\InvalidProgram;
use Cadence\Training\Domain\Exception\ProgramNotFound;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** PUT /program/{id}/objectives — "Modifier les objectifs". */
final class ReviseObjectivesController
{
    public function __construct(private readonly ReviseObjectivesUseCase $useCase, private readonly TenantContext $tenantContext)
    {
    }

    public function __invoke(Request $request, string $id): RedirectResponse
    {
        $request->validate([
            'objectives' => ['present', 'array', 'max:12'],
            'objectives.*.type' => ['required', Rule::enum(ObjectiveType::class)],
            'objectives.*.label' => ['required', 'string', 'max:120'],
            'objectives.*.target_distance_meters' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'objectives.*.target_seconds' => ['nullable', 'integer', 'min:1', 'max:604800'],
            'objectives.*.target_pace_seconds_per_km' => ['nullable', 'numeric', 'min:60', 'max:1800'],
            'objectives.*.target_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ], ['objectives.*.label.required' => 'Chaque objectif a besoin d\'un libellé.']);

        /** @var list<array<string, mixed>> $rows */
        $rows = array_values((array) $request->input('objectives', []));
        $objectives = array_map(static fn (array $o): ObjectiveInput => new ObjectiveInput(
            (string) $o['type'],
            (string) $o['label'],
            isset($o['target_distance_meters']) ? (int) $o['target_distance_meters'] : null,
            isset($o['target_seconds']) ? (int) $o['target_seconds'] : null,
            isset($o['target_pace_seconds_per_km']) ? (float) $o['target_pace_seconds_per_km'] : null,
            isset($o['target_count']) ? (int) $o['target_count'] : null,
        ), $rows);

        try {
            $this->useCase->execute($id, $objectives, new ExecutionContext($this->tenantContext->current()));
        } catch (ProgramNotFound) {
            abort(404);
        } catch (InvalidProgram $e) {
            return back()->withErrors(['objectives' => $e->getMessage()]);
        }

        return back()->with('status', 'Objectifs mis à jour.');
    }
}
