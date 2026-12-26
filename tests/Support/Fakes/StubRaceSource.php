<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use Cadence\RaceCatalog\Application\Port\RaceSource;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Throwable;

/** A source returning canned listings per zone — or breaking midway. */
final class StubRaceSource implements RaceSource
{
    /** @var list<string> */
    public array $askedZones = [];

    /** @param array<string, list<RecordListingInput>> $byZone */
    public function __construct(private readonly string $key, private readonly array $byZone, private readonly ?Throwable $failure = null)
    {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function listings(array $zones): iterable
    {
        foreach ($zones as $zone) {
            $this->askedZones[] = $zone;
            if ($this->failure !== null) {
                throw $this->failure;
            }
            yield from $this->byZone[$zone] ?? [];
        }
    }
}
