<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Eloquent record for the Race aggregate. Infrastructure only.
 *
 * @property string $id
 * @property string $name
 * @property string $city
 * @property string|null $department
 * @property float $latitude
 * @property float $longitude
 * @property list<array<string, mixed>> $editions
 * @property array<string, mixed>|null $corrections
 * @property int $version
 */
final class RaceModel extends Model
{
    use SoftDeletes;

    protected $table = 'races';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = ['id', 'name', 'normalized_name', 'city', 'department', 'latitude', 'longitude', 'editions', 'first_edition_date', 'last_edition_date', 'version', 'corrections'];

    /** @var array<string, string> */
    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'editions' => 'array',
        'corrections' => 'array',
        'version' => 'integer',
    ];

    /** @return HasMany<RaceSourceRefModel, $this> */
    public function sourceRefs(): HasMany
    {
        return $this->hasMany(RaceSourceRefModel::class, 'race_id');
    }
}
