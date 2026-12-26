<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent;

use Cadence\RaceCatalog\Domain\Model\Participation;
use Cadence\RaceCatalog\Domain\Port\ParticipationRepository;
use Cadence\Shared\Domain\TenantId;

final class EloquentParticipationRepository implements ParticipationRepository
{
    public function save(Participation $participation): void
    {
        $s = $participation->toSnapshot();
        ParticipationModel::query()->updateOrCreate(
            ['tenant_id' => $s['tenant_id'], 'race_id' => $s['race_id'], 'edition_date' => $s['edition_date']],
            ['id' => $s['id'], 'event_distance_meters' => $s['event_distance_meters'], 'activity_id' => $s['activity_id'], 'recorded_at' => $participation->recordedAt],
        );
    }

    public function moveEdition(string $raceId, string $fromDate, string $toDate): void
    {
        ParticipationModel::query()->where('race_id', $raceId)->where('edition_date', $fromDate)->update(['edition_date' => $toDate]);
    }

    public function remove(TenantId $tenant, string $raceId, string $editionDate): void
    {
        ParticipationModel::query()->where('tenant_id', $tenant->value)->where('race_id', $raceId)->where('edition_date', $editionDate)->delete();
    }

    public function ofRace(TenantId $tenant, string $raceId): array
    {
        return array_values(ParticipationModel::query()->where('tenant_id', $tenant->value)->where('race_id', $raceId)->get()
            ->map(static fn (ParticipationModel $m): Participation => Participation::fromSnapshot([
                'id' => $m->id,
                'tenant_id' => $m->tenant_id,
                'race_id' => $m->race_id,
                'edition_date' => $m->edition_date,
                'event_distance_meters' => $m->event_distance_meters,
                'activity_id' => $m->activity_id,
                'recorded_at' => $m->recorded_at->format(DATE_ATOM),
            ]))->all());
    }

    public function editionsRun(TenantId $tenant, array $raceIds): array
    {
        if ($raceIds === []) {
            return [];
        }

        return array_values(ParticipationModel::query()->where('tenant_id', $tenant->value)->whereIn('race_id', $raceIds)->get(['race_id', 'edition_date'])
            ->map(static fn (ParticipationModel $m): array => ['race_id' => $m->race_id, 'edition_date' => $m->edition_date])->all());
    }
}
