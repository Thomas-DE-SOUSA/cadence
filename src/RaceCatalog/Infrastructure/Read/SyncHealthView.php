<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Read;

use Cadence\RaceCatalog\Application\Port\RaceSource;
use Cadence\RaceCatalog\Domain\Model\SyncRun;
use Cadence\RaceCatalog\Domain\Port\SyncRunRepository;
use Cadence\RaceCatalog\Domain\Service\SourceHealth;
use Cadence\RaceCatalog\Infrastructure\Source\Finishers\FinishersDiscoverySource;
use Cadence\Shared\Clock\Clock;
use Illuminate\Contracts\Foundation\Application;

/** Each source's health, from its recent passes: the sources screen, the admins' banner, the sync's output. */
final class SyncHealthView
{
    public function __construct(private readonly SyncRunRepository $runs, private readonly Application $app, private readonly Clock $clock)
    {
    }

    /** @return list<array{key: string, name: string, level: 'OK'|'WARNING'|'FAILING', problems: list<string>}> */
    public function bySource(): array
    {
        $runs = array_map(static fn (SyncRun $r): array => $r->toSnapshot(), $this->runs->latest(60));
        $health = [];
        /** @var RaceSource $source */
        foreach ($this->app->tagged('race-catalog.sources') as $source) {
            $own = array_values(array_filter($runs, static fn (array $r): bool => $r['source'] === $source->key()));
            $health[] = ['key' => $source->key(), 'name' => RaceView::sourceName($source->key()), ...SourceHealth::of($own, $this->clock->now(), $source->key() !== FinishersDiscoverySource::KEY)];
        }

        return $health;
    }

    /** @return list<array{key: string, name: string, level: 'OK'|'WARNING'|'FAILING', problems: list<string>}> only the sources needing a look */
    public function troubles(): array
    {
        return array_values(array_filter($this->bySource(), static fn (array $h): bool => $h['level'] !== 'OK'));
    }
}
