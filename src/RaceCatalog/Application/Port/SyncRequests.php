<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\Port;

/**
 * A manual "sync now" from the app: recorded here, picked up by the scheduler
 * within a minute (a full sync takes minutes — never inside a web request).
 */
interface SyncRequests
{
    public function request(): void;

    public function isPending(): bool;

    /** True (and clears the request) when a sync was asked for. */
    public function take(): bool;
}
