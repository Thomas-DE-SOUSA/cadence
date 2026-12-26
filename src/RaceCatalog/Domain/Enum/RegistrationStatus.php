<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Enum;

enum RegistrationStatus: string
{
    case NOT_YET_OPEN = 'NOT_YET_OPEN';
    case OPEN = 'OPEN';
    case FULL = 'FULL';
    case CLOSED = 'CLOSED';
    case UNKNOWN = 'UNKNOWN';
}
