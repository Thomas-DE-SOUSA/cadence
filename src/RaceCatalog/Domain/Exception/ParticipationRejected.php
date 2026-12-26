<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Exception;

use Cadence\Shared\Domain\DomainException;

final class ParticipationRejected extends DomainException
{
    public static function because(RaceCatalogErrorCode $code, string $message): self
    {
        return new self($code, $message);
    }
}
