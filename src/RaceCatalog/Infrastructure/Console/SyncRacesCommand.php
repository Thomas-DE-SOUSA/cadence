<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Console;

use Cadence\RaceCatalog\Infrastructure\Read\SyncHealthView;
use Cadence\RaceCatalog\Application\UseCase\WatchFollowedRaces\WatchFollowedRacesUseCase;
use Cadence\RaceCatalog\Application\Port\SyncRequests;
use Cadence\RaceCatalog\Application\UseCase\SyncCatalog\SyncCatalogInput;
use Cadence\RaceCatalog\Application\UseCase\SyncCatalog\SyncCatalogUseCase;
use Illuminate\Console\Command;

/** `php artisan races:sync` — run nightly by the scheduler, or by hand. */
final class SyncRacesCommand extends Command
{
    protected $signature = 'races:sync
        {--source= : Only this source (e.g. DATATOURISME)}
        {--zone=* : Region codes (default: config cadence.trailfinder.zones)}
        {--manual : Log the run as manual instead of nightly}
        {--if-requested : Run only if a sync was asked for from the app (checked every minute)}';

    protected $description = 'Synchronise the Trailfinder race catalogue from its sources';

    public function handle(SyncCatalogUseCase $sync, SyncRequests $requests, WatchFollowedRacesUseCase $watch, SyncHealthView $health): int
    {
        $requested = (bool) $this->option('if-requested');
        if ($requested && ! $requests->take()) {
            return self::SUCCESS;
        }

        /** @var list<string> $zones */
        $zones = array_values(array_filter((array) $this->option('zone')));
        if ($zones === []) {
            /** @var list<string> $zones */
            $zones = config('cadence.trailfinder.zones');
        }
        $source = $this->option('source');

        $runs = $sync->execute(new SyncCatalogInput($zones, $this->option('manual') || $requested ? 'MANUAL' : 'NIGHTLY', is_string($source) ? $source : null));

        $this->table(
            ['Source', 'Status', 'Read', 'New', 'New editions', 'Revised', 'Unchanged', 'Rejected', 'Error'],
            array_map(static fn (array $r): array => [$r['source'], $r['status'], $r['read'], $r['discovered'], $r['editions_added'], $r['revised'], $r['unchanged'], $r['rejected'], $r['error'] ?? ''], $runs),
        );

        // The catalogue is fresh: the followed races raise their alerts.
        $this->line(sprintf('Alerts raised: %d', $watch->execute()));
        foreach ($health->troubles() as $h) {
            $this->warn(sprintf('Health %s %s: %s', $h['key'], $h['level'], implode(' ', $h['problems'])));
        }

        return in_array('FAILED', array_column($runs, 'status'), true) ? self::FAILURE : self::SUCCESS;
    }
}
