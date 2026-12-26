<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\SyncCatalog;

use Cadence\RaceCatalog\Application\Port\RaceSource;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Domain\Exception\InvalidListing;
use Cadence\RaceCatalog\Domain\Model\SyncRun;
use Cadence\RaceCatalog\Domain\Port\SyncRunRepository;
use Cadence\Shared\Clock\Clock;
use Cadence\Shared\Identifier\IdGenerator;
use Throwable;

/**
 * Reads every source over the sync zones and folds each listing into the
 * catalogue. One bad listing is skipped; one broken source fails its own run
 * only. Each source pass is logged as a SyncRun.
 *
 * @phpstan-import-type SyncRunSnapshot from SyncRun
 */
final readonly class SyncCatalogUseCase
{
    /** @param iterable<RaceSource> $sources */
    public function __construct(
        private iterable $sources,
        private RecordListingUseCase $recordListing,
        private SyncRunRepository $runs,
        private IdGenerator $ids,
        private Clock $clock,
    ) {
    }

    /** @return list<SyncRunSnapshot> */
    public function execute(SyncCatalogInput $input): array
    {
        $done = [];
        foreach ($this->sources as $source) {
            if ($input->source !== null && strtoupper($input->source) !== $source->key()) {
                continue;
            }

            $run = SyncRun::start($this->ids->generate(), $source->key(), $input->trigger, $this->clock->now());
            $this->runs->save($run); // visible as running while it reads
            try {
                foreach ($source->listings($input->zones) as $listing) {
                    try {
                        $run->recorded($this->recordListing->execute($listing)->outcome);
                    } catch (InvalidListing $e) {
                        $run->rejected($listing->name, $e->getMessage());
                    }
                }
                $run->succeed($this->clock->now());
            } catch (Throwable $e) {
                $run->fail($e->getMessage(), $this->clock->now());
            }

            $this->runs->save($run);
            $done[] = $run->toSnapshot();
        }

        return $done;
    }
}
