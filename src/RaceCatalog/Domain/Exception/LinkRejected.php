<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Exception;

use Cadence\Shared\Domain\DomainException;

/** A race page given by link could not be turned into a race. */
final class LinkRejected extends DomainException
{
    public static function because(RaceCatalogErrorCode $code, string $message): self
    {
        return new self($code, $message);
    }
}
