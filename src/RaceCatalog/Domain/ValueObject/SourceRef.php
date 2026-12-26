<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\ValueObject;

/** Where a race was read: a source (FFA, NJUKO…) and its own identifier there. */
final class SourceRef
{
    private function __construct(public readonly string $source, public readonly string $externalId)
    {
    }

    public static function of(string $source, string $externalId): self
    {
        return new self(strtoupper(trim($source)), trim($externalId));
    }

    public function equals(self $other): bool
    {
        return $this->source === $other->source && $this->externalId === $other->externalId;
    }

    /** @return array{source: string, external_id: string} */
    public function toArray(): array
    {
        return ['source' => $this->source, 'external_id' => $this->externalId];
    }
}
