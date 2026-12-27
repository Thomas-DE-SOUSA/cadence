<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Console;

use Cadence\RaceCatalog\Application\UseCase\WatchFollowedRaces\WatchFollowedRacesUseCase;
use Illuminate\Console\Command;

/** Raises the alerts of followed races (also run at the end of every races:sync). */
final class WatchFollowedRacesCommand extends Command
{
    protected $signature = 'races:watch';

    protected $description = 'Raise the alerts of followed races (registration opened or closed, race in three weeks)';

    public function handle(WatchFollowedRacesUseCase $watch): int
    {
        $this->line(sprintf('Alerts raised: %d', $watch->execute()));

        return self::SUCCESS;
    }
}
