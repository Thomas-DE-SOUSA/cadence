<?php

declare(strict_types=1);

namespace Cadence\Training\Domain\Service;

use DateTimeImmutable;

/**
 * How much D+ to climb each week of a preparation, Monday to Sunday: from half
 * the peak in the first week, rising steadily to the peak, held the two weeks before
 * the taper (60 % the week before, 30 % race week). Rounded to 50 m. Pure.
 */
final class WeeklyGainPlan
{
    private const START_SHARE = 0.5;

    private const TAPER = [0.6, 0.3];

    /** @return list<array{weekStart: string, target: int}> one entry per Monday, from the start's week to the race's */
    public static function of(string $startDate, string $raceDate, int $peakGainMeters): array
    {
        $first = self::monday($startDate);
        $last = self::monday($raceDate);
        if ($last < $first || $peakGainMeters <= 0) {
            return [];
        }
        $weeks = (int) round(($last->getTimestamp() - $first->getTimestamp()) / (7 * 86400)) + 1;
        $build = max(0, $weeks - count(self::TAPER));

        $plan = [];
        for ($i = 0; $i < $weeks; ++$i) {
            $share = match (true) {
                $i >= $build => self::TAPER[$i - $build],
                $build <= 1 => 1.0,
                default => self::START_SHARE + (1 - self::START_SHARE) * min(1, $i / max(1, $build - 2)),
            };
            $plan[] = ['weekStart' => $first->modify("+{$i} weeks")->format('Y-m-d'), 'target' => (int) (round($peakGainMeters * $share / 50) * 50)];
        }

        return $plan;
    }

    public static function monday(string $date): DateTimeImmutable
    {
        $d = new DateTimeImmutable(substr($date, 0, 10));

        return $d->modify('-'.((int) $d->format('N') - 1).' days');
    }
}
