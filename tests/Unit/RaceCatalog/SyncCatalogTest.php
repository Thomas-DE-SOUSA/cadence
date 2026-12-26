<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Application\UseCase\SyncCatalog\SyncCatalogInput;
use Cadence\RaceCatalog\Application\UseCase\SyncCatalog\SyncCatalogUseCase;
use Tests\Support\Fakes\FixedClock;
use Tests\Support\Fakes\FixedIdGenerator;
use Tests\Support\Fakes\InMemoryRaceRepository;
use Tests\Support\Fakes\InMemorySyncRunRepository;
use Tests\Support\Fakes\RecordingAuditTrail;
use Tests\Support\Fakes\RecordingEventPublisher;
use Tests\Support\Fakes\StubRaceSource;

function sourceListing(string $id, string $name, float $lat = 47.55, array $events = [], string $date = '2027-03-01'): RecordListingInput
{
    return new RecordListingInput('STUB', $id, $name, 'Ville', '56', $lat, -2.5, $date, null, null, 'UNKNOWN', $events);
}

beforeEach(function (): void {
    $this->races = new InMemoryRaceRepository();
    $this->runs = new InMemorySyncRunRepository();
    $this->clock = FixedClock::at('2026-12-27T03:00:00+00:00');
    $ids = new FixedIdGenerator(array_map(fn (int $i) => sprintf('01900000-0000-7000-8000-%012d', $i), range(1, 50)));
    $this->record = new RecordListingUseCase($this->races, $ids, $this->clock, new RecordingEventPublisher(), new RecordingAuditTrail());
    $this->sync = fn (array $sources) => new SyncCatalogUseCase($sources, $this->record, $this->runs, $ids, $this->clock);
});

describe('Feature: Synchronising the catalogue from its sources', function (): void {
    it('records every listing of every source for the zones, and logs one run per source with its counts', function (): void {
        $a = new StubRaceSource('DATATOURISME', ['bre' => [sourceListing('1', 'Trail A'), sourceListing('2', 'Trail B')], 'idf' => [sourceListing('3', 'Trail C', 48.85)]]);
        $b = new StubRaceSource('OTHER', ['bre' => [sourceListing('9', 'Trail A', 47.55, [new RaceEventInput('', 21000, 400, 'TRAIL', null, null)])]]);

        $runs = ($this->sync)([$a, $b])->execute(new SyncCatalogInput(['bre', 'idf'], 'NIGHTLY', null));

        expect($this->races->count())->toBe(3)
            ->and($a->askedZones)->toBe(['bre', 'idf'])
            ->and(array_column($runs, 'source'))->toBe(['DATATOURISME', 'OTHER'])
            ->and($runs[0])->toMatchArray(['status' => 'SUCCEEDED', 'trigger' => 'NIGHTLY', 'read' => 3, 'discovered' => 3, 'revised' => 0, 'rejected' => 0, 'started_at' => '2026-12-27T03:00:00+00:00'])
            ->and($runs[1])->toMatchArray(['read' => 1, 'discovered' => 0, 'revised' => 1])
            ->and($this->runs->all())->toHaveCount(2);
    });

    it('counts unchanged listings on a second pass', function (): void {
        $a = new StubRaceSource('DATATOURISME', ['bre' => [sourceListing('1', 'Trail A')]]);
        ($this->sync)([$a])->execute(new SyncCatalogInput(['bre'], 'NIGHTLY', null));
        $runs = ($this->sync)([$a])->execute(new SyncCatalogInput(['bre'], 'MANUAL', null));

        expect($runs[0])->toMatchArray(['trigger' => 'MANUAL', 'unchanged' => 1, 'discovered' => 0]);
    });

    it('skips an invalid listing, counts it as rejected and keeps a sample of the reasons', function (): void {
        $a = new StubRaceSource('DATATOURISME', ['bre' => [sourceListing('1', 'Trail A', 123.0), sourceListing('2', 'Trail B')]]);

        $runs = ($this->sync)([$a])->execute(new SyncCatalogInput(['bre'], 'NIGHTLY', null));

        expect($runs[0])->toMatchArray(['status' => 'SUCCEEDED', 'read' => 2, 'discovered' => 1, 'rejected' => 1])
            ->and($runs[0]['rejections'][0])->toContain('Trail A');
    });

    it('marks a source run failed when the source breaks, and still runs the other sources', function (): void {
        $broken = new StubRaceSource('DATATOURISME', [], new RuntimeException('data.gouv.fr unreachable'));
        $ok = new StubRaceSource('OTHER', ['bre' => [sourceListing('1', 'Trail A')]]);

        $runs = ($this->sync)([$broken, $ok])->execute(new SyncCatalogInput(['bre'], 'NIGHTLY', null));

        expect($runs[0])->toMatchArray(['status' => 'FAILED', 'error' => 'data.gouv.fr unreachable'])
            ->and($runs[1]['status'])->toBe('SUCCEEDED')
            ->and($this->races->count())->toBe(1);
    });

    it('runs only the requested source when one is named', function (): void {
        $a = new StubRaceSource('DATATOURISME', ['bre' => [sourceListing('1', 'Trail A')]]);
        $b = new StubRaceSource('OTHER', ['bre' => [sourceListing('2', 'Trail B')]]);

        $runs = ($this->sync)([$a, $b])->execute(new SyncCatalogInput(['bre'], 'MANUAL', 'other'));

        expect(array_column($runs, 'source'))->toBe(['OTHER']);
    });
});
