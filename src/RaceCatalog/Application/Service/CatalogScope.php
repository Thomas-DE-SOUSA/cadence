<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\Service;

use Cadence\Shared\Domain\TenantId;

/** The race catalogue is global: its mutations are audited under this system scope. */
final class CatalogScope
{
    public const TENANT = 'system-race-catalog';

    public static function tenant(): TenantId
    {
        return TenantId::fromString(self::TENANT);
    }
}
