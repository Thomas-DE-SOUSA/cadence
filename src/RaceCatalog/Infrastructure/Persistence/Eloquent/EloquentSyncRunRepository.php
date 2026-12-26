<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent;

use Cadence\RaceCatalog\Domain\Model\SyncRun;
use Cadence\RaceCatalog\Domain\Port\SyncRunRepository;
use DateTimeImmutable;

/** @phpstan-import-type SyncRunSnapshot from SyncRun */
final class EloquentSyncRunRepository implements SyncRunRepository
{
    public function save(SyncRun $run): void
    {
        $s = $run->toSnapshot();
        SyncRunModel::query()->updateOrCreate(['id' => $s['id']], [
            ...$s,
            'started_at' => self::toDb($s['started_at']),
            'finished_at' => $s['finished_at'] !== null ? self::toDb($s['finished_at']) : null,
        ]);
    }

    public function latest(int $limit): array
    {
        return array_values(SyncRunModel::query()->orderByDesc('started_at')->limit($limit)->get()
            ->map(static function (SyncRunModel $m): SyncRun {
                /** @var SyncRunSnapshot $s */
                $s = [
                    ...$m->only(['id', 'source', 'trigger', 'status', 'read', 'discovered', 'editions_added', 'revised', 'unchanged', 'rejected', 'rejections', 'error']),
                    'started_at' => self::fromDb((string) $m->getAttribute('started_at')),
                    'finished_at' => $m->getAttribute('finished_at') !== null ? self::fromDb((string) $m->getAttribute('finished_at')) : null,
                ];

                return SyncRun::fromSnapshot($s);
            })->all());
    }

    private static function toDb(string $atom): string
    {
        return (new DateTimeImmutable($atom))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private static function fromDb(string $utc): string
    {
        return (new DateTimeImmutable($utc, new \DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
