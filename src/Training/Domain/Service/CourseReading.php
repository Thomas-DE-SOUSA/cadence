<?php

declare(strict_types=1);

namespace Cadence\Training\Domain\Service;

use Cadence\Training\Domain\ValueObject\RaceCourse;

/**
 * Reads a race course the way a coach would: how hilly it is, its longest climb,
 * its steepest kilometre, where the climbing sits, and what that asks of training.
 * Pure: the same course always gives the same reading.
 *
 * @phpstan-type Climb array{gainMeters: int, lengthMeters: int, gradePercent: int, startMeters: int}
 * @phpstan-type Reading array{terrain: string, gainPerKm: ?int, longestClimb: ?Climb, steepestKm: ?array{gradePercent: int, atMeters: int}, descentMeters: ?int, lastThirdShare: ?int, peakWeekGainMeters: ?int, advice: list<string>}
 */
final class CourseReading
{
    public const FLAT = 'FLAT';
    public const ROLLING = 'ROLLING';
    public const HILLY = 'HILLY';
    public const MOUNTAIN = 'MOUNTAIN';
    public const UNKNOWN = 'UNKNOWN';

    /** A climb goes on through dips shallower than this. */
    private const CLIMB_BREAK_METERS = 20;

    /** Only climbs of at least this much are worth naming. */
    private const NOTABLE_CLIMB_METERS = 80;

    /** @return Reading */
    public static function of(RaceCourse $course): array
    {
        $km = max(0.1, $course->distanceMeters / 1000);
        $gain = $course->elevationGainMeters;
        $gainPerKm = $gain !== null ? (int) round($gain / $km) : null;
        $terrain = match (true) {
            $gainPerKm === null => $course->trail ? self::UNKNOWN : self::FLAT,
            $gainPerKm < 10 => self::FLAT,
            $gainPerKm < 25 => self::ROLLING,
            $gainPerKm < 45 => self::HILLY,
            default => self::MOUNTAIN,
        };

        $p = count($course->profile) >= 2 ? $course->profile : [];
        $climb = $p !== [] ? self::longestClimb($p) : null;
        $steepest = $p !== [] ? self::steepestKm($p) : null;
        $descent = $p !== [] ? self::descent($p) : null;
        $lastThird = $p !== [] ? self::lastThirdShare($p) : null;
        $peakWeek = in_array($terrain, [self::HILLY, self::MOUNTAIN], true) && $gain !== null ? (int) (round(max(500, $gain) / 50) * 50) : null;

        return [
            'terrain' => $terrain,
            'gainPerKm' => $gainPerKm,
            'longestClimb' => $climb,
            'steepestKm' => $steepest,
            'descentMeters' => $descent,
            'lastThirdShare' => $lastThird,
            'peakWeekGainMeters' => $peakWeek,
            'advice' => self::advice($terrain, $climb, $steepest, $descent, $lastThird, $peakWeek, $km),
        ];
    }

    /** The reading as a prompt section for the planner (French, like the rest of the prompt). */
    public static function brief(RaceCourse $course): string
    {
        $r = self::of($course);
        $lines = [sprintf('%s — %s : %s km', $course->raceName, $course->eventName, self::km($course->distanceMeters))
            .($course->elevationGainMeters !== null ? sprintf(', %d m D+ (%d m/km)', $course->elevationGainMeters, $r['gainPerKm']) : ', D+ inconnu')
            .($course->trail ? ', trail' : ', route')];
        if ($r['longestClimb'] !== null) {
            $c = $r['longestClimb'];
            $lines[] = sprintf('Plus longue montée : %d m sur %s km (%d %% de moyenne), à partir du km %s.', $c['gainMeters'], self::km($c['lengthMeters']), $c['gradePercent'], self::km($c['startMeters']));
        }
        if ($r['steepestKm'] !== null) {
            $lines[] = sprintf('Kilomètre le plus raide : %d %% (vers le km %s).', $r['steepestKm']['gradePercent'], self::km($r['steepestKm']['atMeters']));
        }
        if ($r['descentMeters'] !== null) {
            $lines[] = sprintf('D- total : %d m.', $r['descentMeters']);
        }
        if ($r['lastThirdShare'] !== null) {
            $lines[] = sprintf('Part du D+ dans le dernier tiers : %d %%.', $r['lastThirdShare']);
        }
        $lines[] = 'Ce que le parcours demande à l\'entraînement :';
        foreach ($r['advice'] as $a) {
            $lines[] = '- '.$a;
        }

        return implode("\n", $lines);
    }

    /**
     * @param Climb|null                                   $climb
     * @param array{gradePercent: int, atMeters: int}|null $steepest
     *
     * @return list<string>
     */
    private static function advice(string $terrain, ?array $climb, ?array $steepest, ?int $descent, ?int $lastThird, ?int $peakWeek, float $km): array
    {
        $advice = [match ($terrain) {
            self::FLAT => 'Parcours roulant : priorité à l\'allure spécifique et au seuil, pas de séance de côtes dédiée.',
            self::ROLLING => 'Parcours vallonné : une séance de côtes courtes par semaine (8 à 10 × 45 s) et des sorties longues sur terrain vallonné.',
            self::HILLY => 'Parcours exigeant : côtes longues chaque semaine (5 à 6 × 3 min), sorties longues avec du D+, et du travail de descente.',
            self::MOUNTAIN => 'Parcours de montagne : marche active en montée (bâtons si autorisés), sorties longues en montagne, renforcement excentrique des quadriceps et descentes techniques.',
            default => 'D+ inconnu : prévois des sorties longues sur terrain varié et une séance de côtes par semaine.',
        }];
        if ($peakWeek !== null) {
            $advice[] = sprintf('Monter progressivement le D+ hebdomadaire jusqu\'à environ %d m les semaines les plus chargées.', $peakWeek);
        }
        if ($climb !== null && $climb['gainMeters'] >= 250) {
            $advice[] = sprintf('Montées continues de 15 à 30 min (la plus longue de la course : %d m à %d %%).', $climb['gainMeters'], $climb['gradePercent']);
        }
        if ($steepest !== null && $steepest['gradePercent'] >= 15) {
            $advice[] = sprintf('Marche rapide en pente raide : un kilomètre à %d %%.', $steepest['gradePercent']);
        }
        if ($descent !== null && $descent / $km >= 30) {
            $advice[] = sprintf('%d m de D- : renforcement excentrique (squats lents, fentes) et descentes rapides maîtrisées.', $descent);
        }
        if ($lastThird !== null && $lastThird >= 40) {
            $advice[] = sprintf('%d %% du D+ est dans le dernier tiers : garder de la réserve, finir certaines sorties longues en côte.', $lastThird);
        }

        return $advice;
    }

    /**
     * @param list<array{d: int, e: int}> $p
     *
     * @return Climb|null
     */
    private static function longestClimb(array $p): ?array
    {
        $best = null;
        $low = 0;
        $high = 0;
        $n = count($p);
        for ($i = 1; $i <= $n; ++$i) {
            $ends = $i === $n || $p[$i]['e'] <= $p[$high]['e'] - self::CLIMB_BREAK_METERS;
            if ($ends) {
                $gain = $p[$high]['e'] - $p[$low]['e'];
                if ($gain > 0 && ($best === null || $gain > $best[0])) {
                    $best = [$gain, $low, $high];
                }
                if ($i === $n) {
                    break;
                }
                $low = $i;
                $high = $i;
                continue;
            }
            if ($p[$i]['e'] > $p[$high]['e']) {
                $high = $i;
            } elseif ($p[$i]['e'] < $p[$low]['e'] || ($high === $low && $p[$i]['e'] === $p[$low]['e'])) { // lower, or still flat: the climb starts here
                $low = $i;
                $high = $i;
            }
        }
        if ($best === null || $best[0] < self::NOTABLE_CLIMB_METERS) {
            return null;
        }
        $length = max(1, $p[$best[2]]['d'] - $p[$best[1]]['d']);

        return ['gainMeters' => $best[0], 'lengthMeters' => $length, 'gradePercent' => (int) round($best[0] / $length * 100), 'startMeters' => $p[$best[1]]['d']];
    }

    /**
     * @param list<array{d: int, e: int}> $p
     *
     * @return array{gradePercent: int, atMeters: int}|null
     */
    private static function steepestKm(array $p): ?array
    {
        $best = null;
        $j = 0;
        $n = count($p);
        for ($i = 0; $i < $n; ++$i) {
            while ($j < $n - 1 && $p[$j]['d'] - $p[$i]['d'] < 1000) {
                ++$j;
            }
            $span = $p[$j]['d'] - $p[$i]['d'];
            if ($span < 1000) {
                break;
            }
            $grade = ($p[$j]['e'] - $p[$i]['e']) / $span * 100;
            if ($best === null || $grade > $best[0]) {
                $best = [$grade, $p[$i]['d']];
            }
        }

        return $best !== null && $best[0] >= 3 ? ['gradePercent' => (int) round($best[0]), 'atMeters' => $best[1]] : null;
    }

    /** @param list<array{d: int, e: int}> $p */
    private static function descent(array $p): int
    {
        $drop = 0;
        for ($i = 1, $n = count($p); $i < $n; ++$i) {
            $drop += max(0, $p[$i - 1]['e'] - $p[$i]['e']);
        }

        return $drop;
    }

    /** @param list<array{d: int, e: int}> $p */
    private static function lastThirdShare(array $p): ?int
    {
        $total = 0;
        $late = 0;
        $from = $p[count($p) - 1]['d'] * 2 / 3;
        for ($i = 1, $n = count($p); $i < $n; ++$i) {
            $up = max(0, $p[$i]['e'] - $p[$i - 1]['e']);
            $total += $up;
            if ($p[$i]['d'] > $from) {
                $late += $up;
            }
        }

        return $total >= 50 ? (int) round($late / $total * 100) : null;
    }

    private static function km(int $meters): string
    {
        return str_replace('.', ',', (string) round($meters / 1000, 1));
    }
}
