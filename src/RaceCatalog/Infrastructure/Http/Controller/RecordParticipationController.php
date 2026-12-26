<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\Activity\Infrastructure\Gpx\GpxActivityImporter;
use Cadence\RaceCatalog\Application\UseCase\RecordParticipation\RecordParticipationInput;
use Cadence\RaceCatalog\Application\UseCase\RecordParticipation\RecordParticipationUseCase;
use Cadence\RaceCatalog\Domain\Exception\ParticipationRejected;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Port\ParticipationRepository;
use Cadence\Shared\Application\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * POST /races/{raceId}/{date}/participation — "J'y ai participé", with a run
 * already in Cadence (activity_id) or a GPX imported on the way (gpx).
 * DELETE — "Retirer".
 */
final class RecordParticipationController
{
    private const MESSAGES = [
        'RACE_CATALOG_EDITION_NOT_PAST' => "Cette édition n'a pas encore eu lieu.",
        'RACE_CATALOG_ACTIVITY_DATE_MISMATCH' => "Cette sortie n'est pas du jour de la course.",
        'RACE_CATALOG_ACTIVITY_NOT_FOUND' => 'Sortie introuvable.',
        'RACE_CATALOG_EVENT_NOT_FOUND' => "Choisis l'épreuve courue.",
    ];

    public function __construct(
        private readonly RecordParticipationUseCase $record,
        private readonly ParticipationRepository $participations,
        private readonly GpxActivityImporter $importer,
        private readonly TenantContext $tenant,
    ) {
    }

    public function store(Request $request, string $raceId, string $date): RedirectResponse
    {
        $request->validate([
            'event' => ['nullable', 'integer', 'min:1'],
            'activity_id' => ['required_without:gpx', 'nullable', 'string', 'max:64'],
            'gpx' => ['required_without:activity_id', 'nullable', 'file', 'max:8192'],
        ]);
        $tenant = $this->tenant->current();

        $activityId = (string) $request->input('activity_id');
        if ($request->hasFile('gpx')) {
            /** @var UploadedFile $file */
            $file = $request->file('gpx');
            try {
                $activityId = $this->importer->import((string) $file->get(), $tenant)['activityId'];
            } catch (RuntimeException $e) {
                return back()->withErrors(['gpx' => $e->getMessage()]);
            }
        }

        try {
            $this->record->execute(new RecordParticipationInput($tenant, $raceId, $date, $request->filled('event') ? $request->integer('event') : null, $activityId));
        } catch (ParticipationRejected $e) {
            abort_if($e->code() === RaceCatalogErrorCode::RACE_NOT_FOUND->value, 404);

            return back()->withErrors(['participation' => self::MESSAGES[$e->code()] ?? $e->getMessage()]);
        }

        return back()->with('status', 'Course ajoutée à ton historique.');
    }

    public function destroy(string $raceId, string $date): RedirectResponse
    {
        $this->participations->remove($this->tenant->current(), $raceId, $date);

        return back()->with('status', 'Participation retirée.');
    }
}
