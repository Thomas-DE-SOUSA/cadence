<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use Cadence\RaceCatalog\Application\Port\ElevationLookup;

/** Answers a fixed elevation profile (repeated), or null to play an unavailable service. */
final class StubElevationLookup implements ElevationLookup
{
    /** @var list<list<array{lat: float, lon: float}>> */
    public array $asked = [];

    /** @param list<float>|null $profile */
    public function __construct(private readonly ?array $profile)
    {
    }

    public function elevations(array $points): ?array
    {
        $this->asked[] = $points;
        if ($this->profile === null) {
            return null;
        }

        return array_map(fn (int $i): float => $this->profile[$i % count($this->profile)], array_keys($points));
    }
}
