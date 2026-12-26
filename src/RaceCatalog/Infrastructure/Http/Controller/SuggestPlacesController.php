<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Application\Port\Geocoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /races/places?q= — address / town suggestions for "Autour de". */
final class SuggestPlacesController
{
    public function __construct(private readonly Geocoder $geocoder)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $query = mb_substr(trim((string) $request->query('q', '')), 0, 120);

        return new JsonResponse(['places' => $this->geocoder->suggest($query)]);
    }
}
