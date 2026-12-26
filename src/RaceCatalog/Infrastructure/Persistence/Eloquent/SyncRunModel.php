<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;

final class SyncRunModel extends Model
{
    protected $table = 'race_sync_runs';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = ['id', 'source', 'trigger', 'status', 'started_at', 'finished_at', 'read', 'discovered', 'editions_added', 'revised', 'unchanged', 'rejected', 'rejections', 'error'];

    /** @var array<string, string> */
    protected $casts = [
        'read' => 'integer',
        'discovered' => 'integer',
        'editions_added' => 'integer',
        'revised' => 'integer',
        'unchanged' => 'integer',
        'rejected' => 'integer',
        'rejections' => 'array',
    ];
}
