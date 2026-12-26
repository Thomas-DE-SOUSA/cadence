<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Provider;

use Cadence\RaceCatalog\Application\Port\SyncRequests;
use Illuminate\Contracts\Cache\Repository as Cache;

final class CacheSyncRequests implements SyncRequests
{
    private const KEY = 'race-catalog:sync-requested';

    public function __construct(private readonly Cache $cache)
    {
    }

    public function request(): void
    {
        $this->cache->put(self::KEY, true, 60 * 60);
    }

    public function isPending(): bool
    {
        return (bool) $this->cache->get(self::KEY, false);
    }

    public function take(): bool
    {
        return (bool) $this->cache->pull(self::KEY, false);
    }
}
