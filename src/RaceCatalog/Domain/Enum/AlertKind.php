<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Enum;

/** What a followed race tells the athlete. */
enum AlertKind: string
{
    case REGISTRATION_OPENED = 'REGISTRATION_OPENED';
    case REGISTRATION_CLOSED = 'REGISTRATION_CLOSED';
    case RACE_SOON = 'RACE_SOON';
}
