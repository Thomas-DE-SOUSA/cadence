<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Console;

use Cadence\RaceCatalog\Application\UseCase\TidyCityNames\TidyCityNamesUseCase;
use Illuminate\Console\Command;

/** One-off catch-up: official town names for the races already in the catalogue. */
final class TidyCityNamesCommand extends Command
{
    protected $signature = 'races:tidy-cities {--dry-run : list the renames without saving them}';

    protected $description = 'Give every race town its official name (IGN)';

    public function handle(TidyCityNamesUseCase $tidy): int
    {
        $renamed = $tidy->execute((bool) $this->option('dry-run'));
        foreach ($renamed as $r) {
            $this->line("{$r['from']} → {$r['to']}");
        }
        $this->info(count($renamed).' town(s) '.($this->option('dry-run') ? 'to rename.' : 'renamed.'));

        return self::SUCCESS;
    }
}
