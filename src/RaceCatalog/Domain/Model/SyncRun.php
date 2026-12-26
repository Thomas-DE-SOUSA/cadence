<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Model;

use Cadence\RaceCatalog\Domain\Enum\ListingOutcome;
use DateTimeImmutable;

/**
 * One pass of one source over the sync zones, with what it did to the
 * catalogue. A log entry: written once when the pass ends.
 *
 * @phpstan-type SyncRunSnapshot array{id: string, source: string, trigger: string, status: string, started_at: string, finished_at: ?string, read: int, discovered: int, editions_added: int, revised: int, unchanged: int, rejected: int, rejections: list<string>, error: ?string}
 */
final class SyncRun
{
    private const MAX_REJECTIONS_KEPT = 10;

    private ?DateTimeImmutable $finishedAt = null;

    private string $status = 'RUNNING';

    private ?string $error = null;

    /** @var array<string, int> */
    private array $counts = ['read' => 0, 'discovered' => 0, 'editions_added' => 0, 'revised' => 0, 'unchanged' => 0, 'rejected' => 0];

    /** @var list<string> */
    private array $rejections = [];

    private function __construct(
        private readonly string $id,
        private readonly string $source,
        private readonly string $trigger,
        private readonly DateTimeImmutable $startedAt,
    ) {
    }

    public static function start(string $id, string $source, string $trigger, DateTimeImmutable $now): self
    {
        return new self($id, $source, $trigger, $now);
    }

    public function recorded(ListingOutcome $outcome): void
    {
        $this->counts['read']++;
        $this->counts[match ($outcome) {
            ListingOutcome::DISCOVERED => 'discovered',
            ListingOutcome::EDITION_ADDED => 'editions_added',
            ListingOutcome::REVISED => 'revised',
            ListingOutcome::UNCHANGED => 'unchanged',
        }]++;
    }

    public function rejected(string $listing, string $reason): void
    {
        $this->counts['read']++;
        $this->counts['rejected']++;
        if (count($this->rejections) < self::MAX_REJECTIONS_KEPT) {
            $this->rejections[] = "{$listing}: {$reason}";
        }
    }

    public function succeed(DateTimeImmutable $now): void
    {
        $this->status = 'SUCCEEDED';
        $this->finishedAt = $now;
    }

    public function fail(string $error, DateTimeImmutable $now): void
    {
        $this->status = 'FAILED';
        $this->error = mb_substr($error, 0, 500);
        $this->finishedAt = $now;
    }

    /** @return SyncRunSnapshot */
    public function toSnapshot(): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source,
            'trigger' => $this->trigger,
            'status' => $this->status,
            'started_at' => $this->startedAt->format(DATE_ATOM),
            'finished_at' => $this->finishedAt?->format(DATE_ATOM),
            'read' => $this->counts['read'],
            'discovered' => $this->counts['discovered'],
            'editions_added' => $this->counts['editions_added'],
            'revised' => $this->counts['revised'],
            'unchanged' => $this->counts['unchanged'],
            'rejected' => $this->counts['rejected'],
            'rejections' => $this->rejections,
            'error' => $this->error,
        ];
    }

    /** @param SyncRunSnapshot $s */
    public static function fromSnapshot(array $s): self
    {
        $run = new self($s['id'], $s['source'], $s['trigger'], new DateTimeImmutable($s['started_at']));
        $run->status = $s['status'];
        $run->finishedAt = $s['finished_at'] !== null ? new DateTimeImmutable($s['finished_at']) : null;
        $run->error = $s['error'];
        $run->rejections = $s['rejections'];
        $run->counts = [
            'read' => $s['read'],
            'discovered' => $s['discovered'],
            'editions_added' => $s['editions_added'],
            'revised' => $s['revised'],
            'unchanged' => $s['unchanged'],
            'rejected' => $s['rejected'],
        ];

        return $run;
    }
}
