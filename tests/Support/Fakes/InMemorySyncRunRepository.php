<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use Cadence\RaceCatalog\Domain\Model\SyncRun;
use Cadence\RaceCatalog\Domain\Port\SyncRunRepository;

final class InMemorySyncRunRepository implements SyncRunRepository
{
    /** @var array<string, SyncRun> */
    private array $runs = [];

    public function save(SyncRun $run): void
    {
        $this->runs[$run->toSnapshot()['id']] = $run;
    }

    public function latest(int $limit): array
    {
        return array_slice(array_reverse(array_values($this->runs)), 0, $limit);
    }

    /** @return list<SyncRun> */
    public function all(): array
    {
        return array_values($this->runs);
    }
}
