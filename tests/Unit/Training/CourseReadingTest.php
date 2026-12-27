<?php

declare(strict_types=1);

use Cadence\Training\Domain\Service\CourseReading;
use Cadence\Training\Domain\ValueObject\RaceCourse;

/** A profile from (km, elevation) pairs, a point every 100 m in between. */
function profileOf(array $knots): array
{
    $points = [];
    for ($k = 1, $n = count($knots); $k < $n; ++$k) {
        [$fromKm, $fromE] = $knots[$k - 1];
        [$toKm, $toE] = $knots[$k];
        for ($d = (int) ($fromKm * 1000); $d < $toKm * 1000; $d += 100) {
            $points[] = ['d' => $d, 'e' => (int) round($fromE + ($toE - $fromE) * ($d - $fromKm * 1000) / (($toKm - $fromKm) * 1000))];
        }
    }
    $last = $knots[count($knots) - 1];
    $points[] = ['d' => (int) ($last[0] * 1000), 'e' => $last[1]];

    return $points;
}

describe('Reading a race course like a coach', function (): void {
    it('calls a road 10 km flat and keeps training on pace, with no hill block', function (): void {
        $r = CourseReading::of(new RaceCourse('Odysséa', '10 km', 10000, null, false));

        expect($r['terrain'])->toBe(CourseReading::FLAT)
            ->and($r['peakWeekGainMeters'])->toBeNull()
            ->and($r['advice'])->toHaveCount(1)
            ->and($r['advice'][0])->toContain('allure spécifique');
    });

    it('grades the terrain by the D+ per km', function (int $gain, string $terrain): void {
        expect(CourseReading::of(new RaceCourse('R', '20 km', 20000, $gain, true))['terrain'])->toBe($terrain);
    })->with([[150, CourseReading::FLAT], [300, CourseReading::ROLLING], [700, CourseReading::HILLY], [1200, CourseReading::MOUNTAIN]]);

    it('finds the longest climb through small dips, the steepest km, the descent and where the climbing sits', function (): void {
        // 0→km 4 flat at 100, km 4→7 up to 520 with a 10 m dip, km 7→12 down to 150, km 12→15 up to 400.
        $profile = profileOf([[0, 100], [4, 100], [5.5, 300], [5.7, 290], [7, 520], [12, 150], [15, 400]]);
        $r = CourseReading::of(new RaceCourse('Trail des Crêtes', '15 km', 15000, 640, true, $profile));

        expect($r['terrain'])->toBe(CourseReading::HILLY)
            ->and($r['longestClimb'])->toBe(['gainMeters' => 420, 'lengthMeters' => 3000, 'gradePercent' => 14, 'startMeters' => 4000])
            ->and($r['steepestKm']['gradePercent'])->toBeGreaterThanOrEqual(17)
            ->and($r['descentMeters'])->toBe(380)
            ->and($r['lastThirdShare'])->toBe(37)
            ->and($r['peakWeekGainMeters'])->toBe(650)
            ->and(implode(' ', $r['advice']))->toContain('Montées continues')->toContain('pente raide')->not->toContain('de D- :');
    });

    it('asks for eccentric strength when the course drops a lot', function (): void {
        $r = CourseReading::of(new RaceCourse('R', '10 km', 10000, 600, true, profileOf([[0, 100], [3, 700], [10, 100]])));

        expect(implode(' ', $r['advice']))->toContain('600 m de D- : renforcement excentrique');
    });

    it('says when most of the climbing waits in the last third', function (): void {
        $r = CourseReading::of(new RaceCourse('R', '12 km', 12000, 500, true, profileOf([[0, 100], [8, 150], [12, 600]])));

        expect($r['lastThirdShare'])->toBe(90)
            ->and(implode(' ', $r['advice']))->toContain('dernier tiers');
    });

    it('writes a brief the planner can follow', function (): void {
        $brief = CourseReading::brief(new RaceCourse('Trail des Crêtes', '15 km', 15000, 680, true, profileOf([[0, 100], [4, 100], [7, 520], [12, 150], [15, 400]])));

        expect($brief)->toStartWith('Trail des Crêtes — 15 km : 15 km, 680 m D+ (45 m/km), trail')
            ->toContain('Plus longue montée : 420 m sur 3 km (14 % de moyenne), à partir du km 4.')
            ->toContain('Ce que le parcours demande à l\'entraînement :');
    });
});
