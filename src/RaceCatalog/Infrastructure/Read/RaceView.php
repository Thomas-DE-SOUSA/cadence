<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Read;

use Cadence\RaceCatalog\Application\Port\AthleteRun;
use Cadence\RaceCatalog\Application\UseCase\SearchRaces\RaceEventResult;
use Cadence\RaceCatalog\Application\UseCase\SearchRaces\RaceResult;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\Participation;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;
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
    private const LOCKED_FIELD_KEYS = ['official_url' => 'officialUrl', 'registration_url' => 'registrationUrl'];

    private const SOURCE_NAMES = ['DATATOURISME' => 'DATAtourisme', 'KLIKEGO' => 'Klikego', 'PROTIMING' => 'Protiming', 'ADEORUN' => 'Adeorun', 'FINISHERS' => 'Finishers (découverte)', 'LINK' => 'Lien ajouté'];

    /**
     * @param array<string, string>                                                                                         $targets "name|date" → program id
     * @param list<array{race_id: string, edition_date: string, event_distance_meters: int, elevation_gain_meters: ?int}> $tracks  tracks of the listed races
     *
     * @return array<string, mixed> RaceSummary
     */
    public static function summary(RaceResult $r, array $targets, array $tracks = [], bool $participated = false): array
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
            'participated' => $participated,
            'targeted' => isset($targets[TrainingRaceTargets::key($r->name, $r->date)]),
        ];
    }

    /**
     * @param array<string, string> $targets
     * @param list<RaceTrack>       $tracks  the edition's tracks
     * @param array<string, array{participation: Participation, run: AthleteRun}> $runs my participations, by edition date
     * @param list<AthleteRun>      $candidates my runs around this (past) edition's day, when I have not said I ran it
     *
     * @return array<string, mixed> RaceDetail
     */
    public static function detail(Race $race, Edition $edition, string $today, array $targets, array $tracks = [], bool $canEdit = false, array $runs = [], array $candidates = []): array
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
                    // Credit for a GPX fetched from a link ("Tracé : TraceDeTrail").
                    'trackSource' => isset($track['source_name']) ? ['name' => $track['source_name'], 'url' => $track['source_url'] ?? null] : null,
                    'startTime' => $e->startTime,
                ];
            }, $edition->events),
            'canEdit' => $canEdit,
            'candidates' => array_map(static fn (AthleteRun $r): array => [
                'activityId' => $r->id,
                'date' => $r->date,
                'distanceMeters' => $r->distanceMeters,
                'movingSeconds' => $r->movingSeconds,
            ], $candidates),
            'editions' => array_map(static fn (Edition $e): array => [
                'editionId' => self::editionId($s['id'], $e->date),
                'year' => (int) $e->year(),
                'date' => $e->date,
                'isPast' => $e->isPastOn($today),
                'participation' => isset($runs[$e->date]) ? self::participation($runs[$e->date]['participation'], $runs[$e->date]['run'], $e) : null,
            ], $race->editions()),
            'sources' => array_map(static fn (array $ref): array => [
                'name' => self::SOURCE_NAMES[$ref['source']] ?? $ref['source'],
                'url' => self::sourceUrl($ref['source'], $ref['external_id'], $edition),
                'readAt' => null,
            ], $s['source_refs']),
            // Screen keys of the fields corrected by hand.
            'lockedFields' => array_map(static fn (string $f): string => self::LOCKED_FIELD_KEYS[$f] ?? $f, $race->lockedFields($edition->year())),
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

    /** @return array<string, mixed> Participation */
    private static function participation(Participation $p, AthleteRun $run, Edition $edition): array
    {
        $event = array_values(array_filter($edition->events, static fn (RaceEvent $e): bool => $e->distanceMeters === $p->eventDistanceMeters))[0] ?? null;
        $points = [];
        $d = 0;
        foreach ($run->track as $i => [$lat, $lon]) {
            if ($i > 0) {
                $d += GeoPoint::fromStorage($run->track[$i - 1][0], $run->track[$i - 1][1])->metersTo(GeoPoint::fromStorage($lat, $lon));
            }
            $points[] = ['d' => $d, 'e' => 0, 'lat' => $lat, 'lon' => $lon];
        }

        return [
            'activityId' => $run->id,
            'eventName' => $event === null ? 'Course' : $event->name,
            'movingSeconds' => $run->movingSeconds,
            'distanceMeters' => $run->distanceMeters,
            'elevationGainMeters' => $run->elevationGainMeters,
            'track' => $points,
        ];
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
            if (abs($t['event_distance_meters'] - $meters) <= $meters * RaceTrack::SAME_EVENT_TOLERANCE) {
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
            'DATATOURISME', 'LINK' => $externalId,
            'KLIKEGO', 'PROTIMING', 'ADEORUN' => $edition->registrationUrl,
            default => null,
        };
    }
}
