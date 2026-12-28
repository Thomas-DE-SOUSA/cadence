<?php

declare(strict_types=1);

namespace Cadence\Training\Domain\Service;

use Cadence\Training\Domain\ValueObject\RaceCourse;

/**
 * A pacing plan for a target time: the course cut in slices (1 km or longer),
 * each with its pace and the clock at its end. Effort is kept even: a slice
 * that climbs is run slower, one that descends a little faster (per the GPX
 * profile when there is one). The start is held back and the finish slightly
 * quicker, then every pace is scaled so the plan ends exactly on the target.
 *
 * @phpstan-import-type ProfilePoint from RaceCourse
 *
 * @phpstan-type PaceSlice array{fromMeters: int, toMeters: int, paceSecondsPerKm: int, elapsedSeconds: int, gainMeters: int, lossMeters: int, note: string}
 */
final class RacePacing
{
    /** Share of the distance run a bit slower at the start, and quicker at the end. */
    private const START_SHARE = 0.12;

    private const FINISH_SHARE = 0.2;

    /**
     * @param list<ProfilePoint> $profile metres from the start → elevation, in course order (may be empty)
     *
     * @return list<PaceSlice>
     */
    public static function plan(int $meters, int $targetSeconds, array $profile = [], int $sliceMeters = 1000): array
    {
        if ($meters <= 0 || $targetSeconds <= 0 || $sliceMeters <= 0) {
            return [];
        }
        // The profile may be a little longer or shorter than the race: read it in proportion.
        $profileLength = $profile === [] ? 0 : $profile[count($profile) - 1]['d'];
        $scale = $profileLength > 0 ? $profileLength / $meters : 1.0;

        $slices = [];
        for ($from = 0; $from < $meters; $from += $sliceMeters) {
            $to = min($meters, $from + $sliceMeters);
            [$gain, $loss] = self::climb($profile, (int) round($from * $scale), (int) round($to * $scale));
            $km = ($to - $from) / 1000;
            $grade = $km > 0 ? ($gain - $loss) / ($to - $from) * 100 : 0.0;
            // ~+3.5 % time per 1 % of climb, ~-1.8 % per 1 % of descent (steep descents gain little).
            $factor = $grade >= 0 ? 1 + 0.035 * min($grade, 15) : 1 - 0.018 * min(-$grade, 8);
            $middle = ($from + $to) / 2 / $meters;
            $note = '';
            if ($middle < self::START_SHARE) {
                $factor *= 1.025;
                $note = 'Départ retenu';
            } elseif ($middle > 1 - self::FINISH_SHARE) {
                $factor *= 0.985;
                $note = 'Finir plus vite si tout va bien';
            }
            if ($grade >= 2) {
                $note = 'Montée : garder l\'effort, pas l\'allure';
            } elseif ($grade <= -2) {
                $note = 'Descente : se laisser aller';
            }
            $slices[] = ['from' => $from, 'to' => $to, 'km' => $km, 'factor' => $factor, 'gain' => $gain, 'loss' => $loss, 'note' => $note];
        }

        $weighted = array_sum(array_map(static fn (array $s): float => $s['km'] * $s['factor'], $slices));
        $base = $targetSeconds / $weighted; // seconds per km at factor 1

        $elapsed = 0.0;
        $plan = [];
        foreach ($slices as $s) {
            $pace = $base * $s['factor'];
            $elapsed += $pace * $s['km'];
            $plan[] = [
                'fromMeters' => $s['from'],
                'toMeters' => $s['to'],
                'paceSecondsPerKm' => (int) round($pace),
                'elapsedSeconds' => (int) round($elapsed),
                'gainMeters' => $s['gain'],
                'lossMeters' => $s['loss'],
                'note' => $s['note'],
            ];
        }

        return $plan;
    }

    /**
     * How much the course's climbs and descents slow an even effort, against the
     * same distance on the flat (1.0 without a profile).
     *
     * @param list<ProfilePoint> $profile
     */
    public static function courseFactor(int $meters, array $profile): float
    {
        if ($meters <= 0 || $profile === []) {
            return 1.0;
        }
        $profileLength = $profile[count($profile) - 1]['d'];
        $scale = $profileLength > 0 ? $profileLength / $meters : 1.0;
        $weighted = 0.0;
        for ($from = 0; $from < $meters; $from += 1000) {
            $to = min($meters, $from + 1000);
            [$gain, $loss] = self::climb($profile, (int) round($from * $scale), (int) round($to * $scale));
            $grade = ($gain - $loss) / ($to - $from) * 100;
            $weighted += ($to - $from) / 1000 * ($grade >= 0 ? 1 + 0.035 * min($grade, 15) : 1 - 0.018 * min(-$grade, 8));
        }

        return $weighted / ($meters / 1000);
    }

    /**
     * Metres climbed and descended between two points of the profile.
     *
     * @param list<ProfilePoint> $profile
     *
     * @return array{0: int, 1: int}
     */
    private static function climb(array $profile, int $from, int $to): array
    {
        $gain = 0;
        $loss = 0;
        $previous = null;
        foreach ($profile as $point) {
            if ($point['d'] <= $from) {
                $previous = $point;

                continue;
            }
            if ($point['d'] > $to) {
                break;
            }
            if ($previous !== null) {
                $delta = $point['e'] - $previous['e'];
                $gain += max(0, $delta);
                $loss += max(0, -$delta);
            }
            $previous = $point;
        }

        return [$gain, $loss];
    }
}
