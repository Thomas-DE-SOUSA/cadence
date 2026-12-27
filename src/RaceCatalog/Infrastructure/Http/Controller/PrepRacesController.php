<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\Service\PrepRaces;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;
use Cadence\Shared\Clock\Clock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /races/prep?date=&meters=&trail=&lat=&lon= — tune-up races before a goal race, around a place. */
final class PrepRacesController
{
    public function __construct(private readonly RaceRepository $races, private readonly Clock $clock)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $in = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'meters' => ['required', 'integer', 'min:1000', 'max:400000'],
            'trail' => ['required', 'boolean'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lon' => ['required', 'numeric', 'between:-180,180'],
        ]);
        $date = (string) $in['date'];
        $meters = (int) $in['meters'];
        $trail = (bool) $in['trail'];
        $origin = GeoPoint::create((float) $in['lat'], (float) $in['lon']);
        $window = PrepRaces::window($date, $meters, $trail);
        $candidates = $this->races->within($origin->boxAround(PrepRaces::RADIUS_METERS), $window['from'], $window['to']);

        return response()->json([
            'window' => $window,
            'races' => PrepRaces::pick($candidates, $date, $meters, $trail, $origin, $this->clock->now()->format('Y-m-d')),
        ]);
    }
}
