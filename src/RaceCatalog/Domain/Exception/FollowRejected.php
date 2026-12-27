<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Exception;

use Cadence\Shared\Domain\DomainException;

/** A race edition the athlete cannot follow (it is over, or unknown). */
final class FollowRejected extends DomainException
{
    public static function because(RaceCatalogErrorCode $code, string $message): self
    {
        return new self($code, $message);
    }
}
