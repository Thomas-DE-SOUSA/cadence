<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Application\UseCase\CorrectRace\CorrectedEventInput;
use Cadence\RaceCatalog\Application\UseCase\CorrectRace\CorrectRaceInput;
use Cadence\RaceCatalog\Application\UseCase\CorrectRace\CorrectRaceUseCase;
use Cadence\RaceCatalog\Domain\Exception\CorrectionRejected;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * PATCH /races/{raceId}/{date} — "Corriger la fiche" (catalogue admins only).
 * Only the fields sent are corrected, and then locked against the sync.
 */
final class CorrectRaceController
{
    private const MESSAGES = [
        'RACE_CATALOG_CITY_UNKNOWN' => 'Ville introuvable.',
    ];

    public function __construct(private readonly CorrectRaceUseCase $correct)
    {
    }

    public function __invoke(Request $request, string $raceId, string $date): RedirectResponse
    {
        abort_unless(ShowSourcesController::isAdmin($request), 403);
        $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'city' => ['sometimes', 'string', 'max:120'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'official_url' => ['sometimes', 'nullable', 'string', 'max:500'],
            'registration_url' => ['sometimes', 'nullable', 'string', 'max:500'],
            'events' => ['sometimes', 'array', 'max:20'],
            'events.*.name' => ['nullable', 'string', 'max:120'],
            'events.*.distance_km' => ['required', 'numeric', 'min:0.1', 'max:400'],
            'events.*.elevation_gain' => ['nullable', 'integer', 'min:0', 'max:20000'],
        ]);

        $edition = [];
        foreach (['date', 'official_url', 'registration_url'] as $field) {
            if ($request->exists($field)) {
                $edition[$field] = $request->input($field);
            }
        }
        /** @var list<array{name?: ?string, distance_km: numeric-string|float|int, elevation_gain?: ?int}>|null $events */
        $events = $request->exists('events') ? array_values((array) $request->input('events')) : null;

        try {
            $this->correct->execute(new CorrectRaceInput(
                $raceId,
                substr($date, 0, 4),
                array_filter(['name' => $request->input('name'), 'city' => $request->input('city')], static fn ($v): bool => is_string($v)),
                $edition,
                $events === null ? null : array_map(static fn (array $e): CorrectedEventInput => new CorrectedEventInput(
                    (string) ($e['name'] ?? ''),
                    (int) round((float) $e['distance_km'] * 1000),
                    isset($e['elevation_gain']) ? (int) $e['elevation_gain'] : null,
                ), $events),
            ));
        } catch (CorrectionRejected $e) {
            abort_if($e->code() === RaceCatalogErrorCode::RACE_NOT_FOUND->value, 404);

            return back()->withErrors(['correction' => self::MESSAGES[$e->code()] ?? $e->getMessage()]);
        }

        $newDate = is_string($edition['date'] ?? null) ? $edition['date'] : $date;

        return redirect()->route('races.show', [$raceId, $newDate])->with('status', 'Fiche corrigée : la synchro ne touchera plus à ces champs.');
    }
}
