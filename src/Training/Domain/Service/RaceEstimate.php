<?php

declare(strict_types=1);

namespace Cadence\Training\Domain\Service;

use DateTimeImmutable;

/**
 * "Réaliste aujourd'hui": the race time the logged runs support on a given day.
 *
 * The best recent effort (3 km or more) is carried to the race distance
 * (Riegel, exponent 1.06), an effort loses weight as it ages (+0.5 % per week
 * after six weeks, at most +8 %), then the course (climbs, trail ground) and
 * the endurance and volume of the last weeks are added. The answer is a range
 * around that time, rounded to the minute. Pure and deterministic.
 *
 * @phpstan-type Run array{date: string, meters: int, seconds: int}
 * @phpstan-type Estimate array{lowSeconds: int, highSeconds: int, centerSeconds: int, effort: Run, longestMeters: int, weeklyMeters: int}
 * @phpstan-type KeySession array{date: string, kind: string, meters: int, seconds: int, runs: int, effect: string}
 */
final class RaceEstimate
{
    private const RIEGEL = 1.06;

    private const MIN_EFFORT_METERS = 3000;

    private const WINDOW_DAYS = 180;

    /** Trail ground (roots, mud, turns) costs a little on top of the climbs. */
    private const TRAIL = 1.02;

    /**
     * @param list<Run> $runs
     *
     * @return Estimate|null null without a qualifying effort in the window
     */
    public static function at(array $runs, string $asOf, int $raceMeters, float $courseFactor, bool $trail): ?array
    {
        $day = new DateTimeImmutable($asOf);
        $since = $day->modify('-'.self::WINDOW_DAYS.' days')->format('Y-m-d');
        $window = array_values(array_filter($runs, static fn (array $r): bool => $r['date'] <= $asOf && $r['date'] > $since && $r['seconds'] > 0));

        $best = null;
        $bestTime = INF;
        foreach ($window as $r) {
            if ($r['meters'] < self::MIN_EFFORT_METERS) {
                continue;
            }
            $weeks = ($day->getTimestamp() - (new DateTimeImmutable($r['date']))->getTimestamp()) / (7 * 86400);
            $age = min(1.08, 1 + 0.005 * max(0.0, $weeks - 6));
            $time = $r['seconds'] * ($raceMeters / $r['meters']) ** self::RIEGEL * $age;
            if ($time < $bestTime) {
                [$best, $bestTime] = [$r, $time];
            }
        }
        if ($best === null) {
            return null;
        }

        $sixWeeks = $day->modify('-42 days')->format('Y-m-d');
        $fourWeeks = $day->modify('-28 days')->format('Y-m-d');
        $longest = 0;
        $volume = 0;
        foreach ($window as $r) {
            if ($r['date'] > $sixWeeks) {
                $longest = max($longest, $r['meters']);
            }
            if ($r['date'] > $fourWeeks) {
                $volume += $r['meters'];
            }
        }
        $weekly = (int) round($volume / 4);
        $ratio = $longest / $raceMeters;
        $penalty = ($ratio >= 0.75 ? 0.0 : ($ratio >= 0.6 ? 0.02 : ($ratio >= 0.4 ? 0.05 : 0.08)))
            + ($weekly < 15000 ? 0.04 : ($weekly < 25000 ? 0.02 : 0.0));

        $center = $bestTime * $courseFactor * ($trail ? self::TRAIL : 1.0) * (1 + $penalty);

        return [
            'lowSeconds' => (int) (round($center * 0.965 / 60) * 60),
            'highSeconds' => (int) (round($center * 1.045 / 60) * 60),
            'centerSeconds' => (int) round($center),
            'effort' => $best,
            'longestMeters' => $longest,
            'weeklyMeters' => $weekly,
        ];
    }

    /**
     * The estimate at the end of every week (Sunday) from `from` to `to`.
     *
     * @param list<Run> $runs
     *
     * @return list<array{weekStart: string, lowSeconds: int, highSeconds: int}>
     */
    public static function weekly(array $runs, string $from, string $to, int $raceMeters, float $courseFactor, bool $trail): array
    {
        $monday = new DateTimeImmutable($from);
        $monday = $monday->modify('-'.((int) $monday->format('N') - 1).' days');
        $out = [];
        for ($week = $monday; $week->format('Y-m-d') <= $to; $week = $week->modify('+7 days')) {
            $sunday = min($week->modify('+6 days')->format('Y-m-d'), $to);
            $e = self::at($runs, $sunday, $raceMeters, $courseFactor, $trail);
            if ($e !== null) {
                $out[] = ['weekStart' => $week->format('Y-m-d'), 'lowSeconds' => $e['lowSeconds'], 'highSeconds' => $e['highSeconds']];
            }
        }

        return $out;
    }

    /**
     * The recent sessions that moved the estimate: long runs, runs at race pace
     * or faster, and short weeks — newest first, at most `limit`.
     *
     * @param list<Run> $runs
     *
     * @return list<KeySession>
     */
    public static function keySessions(array $runs, string $asOf, int $raceMeters, int $targetSeconds, float $courseFactor, bool $trail, int $limit = 4): array
    {
        $day = new DateTimeImmutable($asOf);
        $since = $day->modify('-35 days')->format('Y-m-d');
        // Race pace on the flat: the target with the course taken out.
        $flatRacePace = $targetSeconds / ($courseFactor * ($trail ? self::TRAIL : 1.0)) / ($raceMeters / 1000);
        $center = static function (string $date) use ($runs, $raceMeters, $courseFactor, $trail): ?int {
            $e = self::at($runs, $date, $raceMeters, $courseFactor, $trail);

            return $e['centerSeconds'] ?? null;
        };

        $sessions = [];
        foreach ($runs as $r) {
            if ($r['date'] <= $since || $r['date'] > $asOf || $r['seconds'] <= 0) {
                continue;
            }
            $pace = $r['seconds'] / ($r['meters'] / 1000);
            $kind = $r['meters'] >= max(12000, (int) ($raceMeters * 0.5)) ? 'LONG' : ($r['meters'] >= 5000 && $pace <= $flatRacePace + 3 ? 'RACE_PACE' : null);
            if ($kind === null) {
                continue;
            }
            $before = $center((new DateTimeImmutable($r['date']))->modify('-1 day')->format('Y-m-d'));
            $after = $center($r['date']);
            $effect = $before === null || $after === null ? 'UP' : ($before - $after >= 20 ? 'UP' : ($after - $before >= 20 ? 'DOWN' : 'STEADY'));
            $sessions[] = ['date' => $r['date'], 'kind' => $kind, 'meters' => $r['meters'], 'seconds' => $r['seconds'], 'runs' => 1, 'effect' => $effect];
        }

        // Short weeks: fewer than half the usual runs (over the six weeks before).
        $monday = $day->modify('-'.((int) $day->format('N') - 1).' days');
        for ($w = 1; $w <= 4; $w++) {
            $start = $monday->modify('-'.(7 * $w).' days');
            $count = self::runsBetween($runs, $start->format('Y-m-d'), $start->modify('+6 days')->format('Y-m-d'));
            $usual = self::runsBetween($runs, $start->modify('-42 days')->format('Y-m-d'), $start->modify('-1 day')->format('Y-m-d')) / 6;
            if ($usual >= 2 && $count < $usual / 2) {
                $sessions[] = ['date' => $start->format('Y-m-d'), 'kind' => 'SHORT_WEEK', 'meters' => 0, 'seconds' => 0, 'runs' => $count, 'effect' => 'DOWN'];
            }
        }

        usort($sessions, static fn (array $a, array $b): int => strcmp($b['date'], $a['date']));

        return array_slice($sessions, 0, $limit);
    }

    /** @param list<Run> $runs */
    private static function runsBetween(array $runs, string $from, string $to): int
    {
        return count(array_filter($runs, static fn (array $r): bool => $r['date'] >= $from && $r['date'] <= $to));
    }
}
