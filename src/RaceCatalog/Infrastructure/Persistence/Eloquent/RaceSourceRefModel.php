<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $race_id
 * @property string $source
 * @property string $external_id
 */
final class RaceSourceRefModel extends Model
{
    protected $table = 'race_source_refs';

    /** @var list<string> */
    protected $fillable = ['race_id', 'source', 'external_id'];
}
