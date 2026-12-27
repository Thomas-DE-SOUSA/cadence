<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent;

use Cadence\RaceCatalog\Application\Service\CatalogScope;
use Cadence\RaceCatalog\Domain\Model\Race;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\ValueObject\BoundingBox;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\RaceCatalog\Domain\ValueObject\SourceRef;
use Cadence\Shared\Infrastructure\Outbox\OutboxEventModel;
use Cadence\Shared\Infrastructure\Persistence\ConcurrencyException;
use Cadence\Shared\Infrastructure\Persistence\PersistenceFailure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * @phpstan-import-type RaceSnapshot from Race
 */
final class EloquentRaceRepository implements RaceRepository
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function save(Race $race, array $events): void
    {
        $s = $race->toSnapshot();
        $dates = array_column($s['editions'], 'date');
        if ($dates === []) {
            throw new PersistenceFailure("Race {$s['id']} has no edition.");
        }

        try {
            DB::transaction(function () use ($s, $dates, $events): void {
                $attributes = [
                    'name' => $s['name'],
                    'normalized_name' => $s['normalized_name'],
                    'city' => $s['city'],
                    'department' => $s['department'],
                    'latitude' => $s['latitude'],
                    'longitude' => $s['longitude'],
                    'editions' => $s['editions'],
                    'first_edition_date' => min($dates),
                    'last_edition_date' => max($dates),
                    'version' => $s['version'],
                    'corrections' => $s['corrections'] ?? null,
                ];

                if (! RaceModel::query()->whereKey($s['id'])->exists()) {
                    RaceModel::query()->create(['id' => $s['id'], ...$attributes]);
                } else {
                    // Optimistic lock: only the row still at the version this race was loaded at.
                    $loadedAt = $s['version'] - max(1, count($events));
                    $affected = RaceModel::query()->whereKey($s['id'])->where('version', $loadedAt)->update($attributes);
                    if ($affected === 0) {
                        throw new ConcurrencyException("Race {$s['id']} was modified concurrently.");
                    }
                }

                foreach ($s['source_refs'] as $ref) {
                    RaceSourceRefModel::query()->firstOrCreate(['source' => $ref['source'], 'external_id' => $ref['external_id']], ['race_id' => $s['id']]);
                }

                $first = $s['version'] - count($events) + 1;
                foreach ($events as $i => $event) {
                    OutboxEventModel::query()->create([
                        'id' => (string) Str::orderedUuid(),
                        'aggregate_id' => $event->aggregateId,
                        'aggregate_type' => 'race',
                        'tenant_id' => CatalogScope::TENANT,
                        'event_name' => $event->name(),
                        'payload' => $event->payload(),
                        'version' => $first + $i,
                        'occurred_at' => $event->occurredAt->format(DATE_ATOM),
                        'published' => false,
                    ]);
                }
            });
        } catch (ConcurrencyException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->logger->error('Failed to persist race', ['aggregate_id' => $s['id'], 'exception' => $e->getMessage()]);

            throw new PersistenceFailure('Could not persist the race.', 0, $e);
        }
    }

    public function ofId(RaceId $id): ?Race
    {
        $model = RaceModel::query()->with('sourceRefs')->whereKey($id->value)->first();

        return $model instanceof RaceModel ? Race::fromSnapshot($this->toSnapshot($model)) : null;
    }

    public function ofSourceRef(SourceRef $ref): ?Race
    {
        $raceId = RaceSourceRefModel::query()->where('source', $ref->source)->where('external_id', $ref->externalId)->value('race_id');

        return is_string($raceId) ? $this->ofId(RaceId::fromString($raceId)) : null;
    }

    public function all(): array
    {
        return array_values(RaceModel::query()->with('sourceRefs')->orderBy('id')->get()
            ->map(fn (RaceModel $m): Race => Race::fromSnapshot($this->toSnapshot($m)))->all());
    }

    public function within(BoundingBox $box, ?string $from, ?string $to): array
    {
        $models = RaceModel::query()
            ->with('sourceRefs')
            ->whereBetween('latitude', [$box->south, $box->north])
            ->whereBetween('longitude', [$box->west, $box->east])
            ->when($from !== null, fn ($q) => $q->where('last_edition_date', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('first_edition_date', '<=', $to))
            ->get();

        return array_values($models->map(fn (RaceModel $m): Race => Race::fromSnapshot($this->toSnapshot($m)))->all());
    }

    public function stats(string $today): array
    {
        return [
            'races' => RaceModel::query()->count(),
            'upcoming' => RaceModel::query()->where('last_edition_date', '>=', $today)->count(),
        ];
    }

    /** @return RaceSnapshot */
    private function toSnapshot(RaceModel $m): array
    {
        /** @var RaceSnapshot $snapshot */
        $snapshot = [
            'id' => $m->id,
            'name' => $m->name,
            'normalized_name' => (string) $m->getAttribute('normalized_name'),
            'city' => $m->city,
            'department' => $m->department,
            'latitude' => $m->latitude,
            'longitude' => $m->longitude,
            'source_refs' => array_values($m->sourceRefs->map(fn (RaceSourceRefModel $r): array => ['source' => $r->source, 'external_id' => $r->external_id])->all()),
            'editions' => $m->editions,
            'version' => $m->version,
            'corrections' => $m->corrections,
        ];

        return $snapshot;
    }
}
