<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Port;

use Cadence\RaceCatalog\Domain\Model\SyncRun;

interface SyncRunRepository
{
    public function save(SyncRun $run): void;

    /** @return list<SyncRun> newest first */
    public function latest(int $limit): array;
}
