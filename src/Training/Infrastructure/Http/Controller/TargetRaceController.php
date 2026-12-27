<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure\Http\Controller;

use Cadence\Shared\Application\ExecutionContext;
use Cadence\Shared\Application\TenantContext;
use Cadence\Training\Application\UseCase\TargetRace\TargetRaceUseCase;
use Cadence\Training\Domain\Exception\InvalidProgram;
use Cadence\Training\Domain\Exception\ProgramNotFound;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** PATCH /program/{id}/race — "Choisir la course" on a program. */
final class TargetRaceController
{
    public function __construct(private readonly TargetRaceUseCase $useCase, private readonly TenantContext $tenantContext)
    {
    }

    public function __invoke(Request $request, string $id): RedirectResponse
    {
        $request->validate([
            'race_name' => ['required', 'string', 'max:200'],
            'race_date' => ['required', 'date_format:Y-m-d'],
            'event_meters' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);

        try {
            $this->useCase->execute($id, (string) $request->input('race_name'), (string) $request->input('race_date'),
                $request->filled('event_meters') ? $request->integer('event_meters') : null, new ExecutionContext($this->tenantContext->current()));
        } catch (ProgramNotFound) {
            abort(404);
        } catch (InvalidProgram $e) {
            return back()->withErrors(['race' => $e->getMessage()]);
        }

        return back()->with('status', 'Course rattachée au programme.');
    }
}
