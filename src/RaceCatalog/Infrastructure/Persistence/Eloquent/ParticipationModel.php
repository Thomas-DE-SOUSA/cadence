<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $race_id
 * @property string $edition_date
 * @property int|null $event_distance_meters
 * @property string $activity_id
 * @property \DateTimeImmutable $recorded_at
 */
final class ParticipationModel extends Model
{
    protected $table = 'race_participations';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['recorded_at' => 'immutable_datetime', 'event_distance_meters' => 'integer'];
    }
}
