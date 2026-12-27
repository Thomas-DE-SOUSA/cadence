<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\Finishers;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What each discovered race gave, so a night does not redo the last one's work:
 * a race added is never looked up again; one without a readable official site
 * is retried after a month, one that failed (network, AI) the next night.
 *
 * @phpstan-import-type Candidate from FinishersPages
 */
final class DiscoveryLog
{
    private const RETRY_DAYS = ['NO_WEBSITE' => 30, 'UNREADABLE' => 30, 'FAILED' => 1];

    public function isDue(string $path, DateTimeImmutable $now): bool
    {
        $row = DB::table('race_discoveries')->where('id', $path)->first(['status', 'tried_at']);
        if ($row === null) {
            return true;
        }
        $status = (string) $row->status;
        if ($status === 'ADDED') {
            return false;
        }
        $days = self::RETRY_DAYS[$status] ?? 1;

        return new DateTimeImmutable((string) $row->tried_at) <= $now->modify("-{$days} days");
    }

    /** @param Candidate $c */
    public function record(array $c, string $status, ?string $officialUrl, ?string $reason, DateTimeImmutable $now): void
    {
        DB::table('race_discoveries')->updateOrInsert(['id' => $c['path']], [
            'name' => mb_substr($c['name'], 0, 255),
            'race_date' => $c['date'],
            'city' => mb_substr($c['city'], 0, 255),
            'department' => mb_substr($c['department'], 0, 3),
            'official_url' => $officialUrl === null ? null : mb_substr($officialUrl, 0, 500),
            'status' => $status,
            'reason' => $reason === null ? null : mb_substr($reason, 0, 255),
            'tried_at' => $now->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Upcoming races found but not readable: to add by hand.
     *
     * @return list<array{name: string, date: string, city: string, department: string, officialUrl: ?string, reason: string}>
     */
    public static function toAddByHand(string $today): array
    {
        return array_values(DB::table('race_discoveries')->whereIn('status', ['NO_WEBSITE', 'UNREADABLE'])->where('race_date', '>=', $today)
            ->orderBy('race_date')->limit(50)->get()
            ->map(static fn (object $r): array => [
                'name' => (string) $r->name,
                'date' => substr((string) $r->race_date, 0, 10),
                'city' => (string) $r->city,
                'department' => (string) $r->department,
                'officialUrl' => $r->official_url !== null ? (string) $r->official_url : null,
                'reason' => (string) ($r->reason ?? ''),
            ])->all());
    }
}
