<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Application\UseCase\AddRaceByLink\AnalyseRacePageUseCase;
use Cadence\RaceCatalog\Application\UseCase\AddRaceByLink\RaceDraft;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Domain\Exception\LinkRejected;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Ajouter une course" by link (catalogue admins only).
 * POST /races/link/analyse → the draft (JSON), kept in the session;
 * POST /races/link → adds that draft to the catalogue, then opens its page.
 */
final class AddRaceByLinkController
{
    private const DRAFT = 'race-catalog.link-draft';

    public const MESSAGES = [
        'RACE_CATALOG_LINK_INVALID' => 'Ce lien n\'est pas une adresse web.',
        'RACE_CATALOG_PAGE_FORBIDDEN' => 'Ce site ne permet pas de lire ses pages automatiquement. Colle plutôt le lien du site officiel de la course.',
        'RACE_CATALOG_PAGE_UNREADABLE' => 'La page ne répond pas.',
        'RACE_CATALOG_PAGE_EMPTY' => 'Cette page s\'affiche en JavaScript : rien à lire. Essaie la page d\'inscription de la course.',
        'RACE_CATALOG_NO_RACE_ON_PAGE' => 'Impossible de lire une course sur cette page.',
        'RACE_CATALOG_CITY_UNKNOWN' => 'La ville de la course est introuvable.',
    ];

    public function analyse(Request $request, AnalyseRacePageUseCase $analyse): JsonResponse
    {
        abort_unless(ShowSourcesController::isAdmin($request), 403);
        $request->validate(['url' => ['required', 'string', 'max:255']]);

        try {
            $draft = $analyse->execute((string) $request->input('url'));
        } catch (LinkRejected $e) {
            return new JsonResponse(['message' => self::MESSAGES[$e->code()] ?? $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            report($e);

            return new JsonResponse(['message' => 'L\'analyse de la page a échoué, réessaie.'], 503);
        }
        $request->session()->put(self::DRAFT, $draft->listing);

        return new JsonResponse(['race' => self::payload($draft)]);
    }

    public function store(Request $request, RecordListingUseCase $record): RedirectResponse
    {
        abort_unless(ShowSourcesController::isAdmin($request), 403);
        $listing = $request->session()->pull(self::DRAFT);
        if (! $listing instanceof RecordListingInput) {
            return back()->withErrors(['url' => 'Analyse d\'abord la page.']);
        }
        $added = $record->execute($listing);

        return redirect()->route('races.show', [$added->raceId, $listing->date])->with('status', 'Course ajoutée au catalogue.');
    }

    /** @return array<string, mixed> ExtractedRace on the screen */
    private static function payload(RaceDraft $draft): array
    {
        $l = $draft->listing;

        return [
            'url' => $l->externalId,
            'name' => $l->name,
            'date' => $l->date,
            'city' => $l->city,
            'department' => $l->department ?? '',
            'events' => array_map(static fn (RaceEventInput $e, int $i): array => [
                'id' => 'x'.$i,
                'name' => $e->name !== '' ? $e->name : number_format($e->distanceMeters / 1000, $e->distanceMeters % 1000 === 0 ? 0 : 1, ',', ' ').' km',
                'kind' => $e->kind,
                'distanceMeters' => $e->distanceMeters,
                'elevationGainMeters' => $e->elevationGainMeters,
                'priceEuros' => $e->priceCents === null ? null : $e->priceCents / 100,
                'hasTrack' => false,
            ], $l->events, array_keys($l->events)),
            'confidence' => $draft->confidence,
            'duplicateOf' => $draft->duplicateOf,
        ];
    }
}
