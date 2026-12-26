<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Read;

use Cadence\RaceCatalog\Application\UseCase\SearchRaces\RaceEventResult;
use Cadence\RaceCatalog\Application\UseCase\SearchRaces\RaceResult;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\Race;
use Cadence\RaceCatalog\Domain\Model\RaceEvent;
use Cadence\RaceCatalog\Domain\Model\RaceTrack;
use Cadence\RaceCatalog\Infrastructure\Provider\TrainingRaceTargets;

/**
 * Shapes the catalogue for the Trailfinder screens — the contract is
 * resources/js/features/trailfinder/domain/types.ts.
 */
final class RaceView
{
    private const SOURCE_NAMES = ['DATATOURISME' => 'DATAtourisme', 'KLIKEGO' => 'Klikego', 'PROTIMING' => 'Protiming'];

    /** Two distances within this ratio are the same event (a track follows its event when a source rounds it). */
    private const SAME_EVENT_TOLERANCE = 0.03;

    /**
     * @param array<string, string>                                                                                         $targets "name|date" → program id
     * @param list<array{race_id: string, edition_date: string, event_distance_meters: int, elevation_gain_meters: ?int}> $tracks  tracks of the listed races
     *
     * @return array<string, mixed> RaceSummary
     */
    public static function summary(RaceResult $r, array $targets, array $tracks = []): array
    {
        $mine = array_values(array_filter($tracks, static fn (array $t): bool => $t['race_id'] === $r->raceId && $t['edition_date'] === $r->date));

        return [
            'raceId' => $r->raceId,
            'editionId' => self::editionId($r->raceId, $r->date),
            'name' => $r->name,
            'date' => $r->date,
            'city' => $r->city,
            'department' => $r->department ?? '',
            'lat' => $r->latitude,
            'lon' => $r->longitude,
            'distanceFromOriginMeters' => $r->distanceFromOriginMeters,
            'registration' => self::registration($r->registrationStatus),
            'events' => array_map(static function (RaceEventResult $e) use ($mine): array {
                $track = self::trackOf($e->distanceMeters, $mine);

                return [
                    ...self::event($e->distanceMeters, $e->name, $e->kind, $track['elevation_gain_meters'] ?? $e->elevationGainMeters, $e->priceCents),
                    'hasTrack' => $track !== null,
                ];
            }, $r->events),
            'isPast' => $r->isPast,
            'participated' => false,
            'targeted' => isset($targets[TrainingRaceTargets::key($r->name, $r->date)]),
        ];
    }

    /**
     * @param array<string, string> $targets
     * @param list<RaceTrack>       $tracks  the edition's tracks
     *
     * @return array<string, mixed> RaceDetail
     */
    public static function detail(Race $race, Edition $edition, string $today, array $targets, array $tracks = [], bool $canEdit = false): array
    {
        $tracks = array_map(static fn (RaceTrack $t): array => $t->toSnapshot(), $tracks);
        $s = $race->toSnapshot();
        $programId = $targets[TrainingRaceTargets::key($race->name(), $edition->date)] ?? null;

        return [
            'raceId' => $s['id'],
            'editionId' => self::editionId($s['id'], $edition->date),
            'name' => $s['name'],
            'date' => $edition->date,
            'city' => $s['city'],
            'department' => $s['department'] ?? '',
            'lat' => $s['latitude'],
            'lon' => $s['longitude'],
            'officialUrl' => $edition->officialUrl,
            'registrationUrl' => $edition->registrationUrl,
            'registration' => self::registration($edition->registration->value),
            'registrationOpensAt' => null,
            'isPast' => $edition->isPastOn($today),
            'targeted' => $programId !== null,
            'programId' => $programId,
            'events' => array_map(static function (RaceEvent $e) use ($tracks): array {
                $track = self::trackOf($e->distanceMeters, $tracks);

                return [
                    ...self::event($e->distanceMeters, $e->name, $e->kind->value, $track['elevation_gain_meters'] ?? $e->elevationGainMeters, $e->priceCents),
                    'hasTrack' => $track !== null,
                    'track' => $track['points'] ?? [],
                    'trackDistanceMeters' => $track['distance_meters'] ?? null,
                    'startTime' => $e->startTime,
                ];
            }, $edition->events),
            'canEdit' => $canEdit,
            'editions' => array_map(static fn (Edition $e): array => [
                'editionId' => self::editionId($s['id'], $e->date),
                'year' => (int) $e->year(),
                'date' => $e->date,
                'isPast' => $e->isPastOn($today),
                'participation' => null,
            ], $race->editions()),
            'sources' => array_map(static fn (array $ref): array => [
                'name' => self::SOURCE_NAMES[$ref['source']] ?? $ref['source'],
                'url' => self::sourceUrl($ref['source'], $ref['external_id'], $edition),
                'readAt' => null,
            ], $s['source_refs']),
            'lockedFields' => [],
        ];
    }

    public static function sourceName(string $key): string
    {
        return self::SOURCE_NAMES[$key] ?? $key;
    }

    public static function editionId(string $raceId, string $date): string
    {
        return $raceId.'/'.$date;
    }

    /**
     * @template T of array{event_distance_meters: int}
     *
     * @param list<T> $tracks
     *
     * @return T|null
     */
    private static function trackOf(int $meters, array $tracks): ?array
    {
        foreach ($tracks as $t) {
            if (abs($t['event_distance_meters'] - $meters) <= $meters * self::SAME_EVENT_TOLERANCE) {
                return $t;
            }
        }

        return null;
    }

    /** @return array<string, mixed> RaceEventSummary */
    private static function event(int $meters, string $name, string $kind, ?int $gain, ?int $priceCents): array
    {
        return [
            'id' => (string) $meters,
            'name' => $name,
            'kind' => $kind,
            'distanceMeters' => $meters,
            'elevationGainMeters' => $gain,
            'priceEuros' => $priceCents !== null ? $priceCents / 100 : null,
            'hasTrack' => false,
        ];
    }

    private static function registration(string $status): string
    {
        return $status === 'NOT_YET_OPEN' ? 'NOT_OPEN' : $status;
    }

    private static function sourceUrl(string $source, string $externalId, Edition $edition): ?string
    {
        return match ($source) {
            'DATATOURISME' => $externalId,
            'KLIKEGO', 'PROTIMING' => $edition->registrationUrl,
            default => null,
        };
    }
}
