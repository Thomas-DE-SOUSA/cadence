<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Read;

use Cadence\RaceCatalog\Application\UseCase\SearchRaces\RaceEventResult;
use Cadence\RaceCatalog\Application\UseCase\SearchRaces\RaceResult;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\Race;
use Cadence\RaceCatalog\Domain\Model\RaceEvent;
use Cadence\RaceCatalog\Infrastructure\Provider\TrainingRaceTargets;

/**
 * Shapes the catalogue for the Trailfinder screens — the contract is
 * resources/js/features/trailfinder/domain/types.ts.
 */
final class RaceView
{
    private const SOURCE_NAMES = ['DATATOURISME' => 'DATAtourisme', 'KLIKEGO' => 'Klikego', 'PROTIMING' => 'Protiming'];

    /**
     * @param array<string, string> $targets "name|date" → program id
     *
     * @return array<string, mixed> RaceSummary
     */
    public static function summary(RaceResult $r, array $targets): array
    {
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
            'events' => array_map(static fn (RaceEventResult $e): array => self::event($e->distanceMeters, $e->name, $e->kind, $e->elevationGainMeters, $e->priceCents), $r->events),
            'isPast' => $r->isPast,
            'participated' => false,
            'targeted' => isset($targets[TrainingRaceTargets::key($r->name, $r->date)]),
        ];
    }

    /**
     * @param array<string, string> $targets
     *
     * @return array<string, mixed> RaceDetail
     */
    public static function detail(Race $race, Edition $edition, string $today, array $targets): array
    {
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
            'events' => array_map(static fn (RaceEvent $e): array => [
                ...self::event($e->distanceMeters, $e->name, $e->kind->value, $e->elevationGainMeters, $e->priceCents),
                'track' => [],
                'startTime' => $e->startTime,
            ], $edition->events),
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
