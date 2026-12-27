<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $race_id
 * @property string $edition_date
 * @property int $event_distance_meters
 * @property int $distance_meters
 * @property int|null $elevation_gain_meters
 * @property list<array{d: int, e: int, lat: float, lon: float}> $points
 * @property \Illuminate\Support\Carbon $attached_at
 * @property string|null $source_name
 * @property string|null $source_url
 */
final class RaceTrackModel extends Model
{
    protected $table = 'race_tracks';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['points' => 'array', 'attached_at' => 'immutable_datetime', 'event_distance_meters' => 'integer', 'distance_meters' => 'integer', 'elevation_gain_meters' => 'integer'];
    }
}
