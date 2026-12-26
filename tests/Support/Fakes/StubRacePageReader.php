<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use Cadence\RaceCatalog\Application\Port\RacePageReader;
use Cadence\RaceCatalog\Domain\Exception\LinkRejected;

final class StubRacePageReader implements RacePageReader
{
    /** @var list<string> */
    public array $read = [];

    public function __construct(private readonly string $text = 'Trail des Chaos…', private readonly ?LinkRejected $error = null)
    {
    }

    public function read(string $url): string
    {
        $this->read[] = $url;
        if ($this->error !== null) {
            throw $this->error;
        }

        return $this->text;
    }
}
