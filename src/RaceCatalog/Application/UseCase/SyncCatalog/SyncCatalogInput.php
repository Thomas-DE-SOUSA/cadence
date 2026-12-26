<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\SyncCatalog;

final readonly class SyncCatalogInput
{
    /**
     * @param list<string> $zones   region codes (bre, idf…)
     * @param string       $trigger NIGHTLY | MANUAL
     * @param ?string      $source  only this source key, or every source when null
     */
    public function __construct(public array $zones, public string $trigger, public ?string $source)
    {
    }
}
