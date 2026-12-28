<?php

declare(strict_types=1);

use Cadence\Training\Domain\Service\RaceEstimate;
use Cadence\Training\Domain\Service\RacePacing;

describe('RaceEstimate', function (): void {
    it('needs an effort of 3 km or more in the last six months', function (): void {
        expect(RaceEstimate::at([['date' => '2027-01-10', 'meters' => 2000, 'seconds' => 480]], '2027-01-20', 26550, 1.0, true))->toBeNull()
            ->and(RaceEstimate::at([['date' => '2026-05-01', 'meters' => 10000, 'seconds' => 2555]], '2027-01-20', 26550, 1.0, true))->toBeNull();
    });

    it('carries the best effort to the race, then adds the course, the trail and the missing endurance', function (): void {
        $fresh = RaceEstimate::at([
            ['date' => '2027-01-17', 'meters' => 20000, 'seconds' => 6620],
            ['date' => '2027-01-10', 'meters' => 10000, 'seconds' => 2555],
        ], '2027-01-20', 26550, 1.03, true);
        // Riegel: 2555 × 2.655^1.06 ≈ 7190 s, × 1.03 (course) × 1.02 (trail) × 1.04 (20 km ≥ 75 %: no endurance penalty; 7.5 km a week: +4 %) ≈ 7856 s.
        expect($fresh['effort']['meters'])->toBe(10000)
            ->and($fresh['centerSeconds'])->toBeGreaterThan(7800)->toBeLessThan(7900)
            ->and($fresh['lowSeconds'])->toBeLessThan($fresh['centerSeconds'])
            ->and($fresh['highSeconds'])->toBeGreaterThan($fresh['centerSeconds'])
            ->and($fresh['lowSeconds'] % 60)->toBe(0);

        $old = RaceEstimate::at([['date' => '2026-08-19', 'meters' => 10000, 'seconds' => 2555]], '2027-01-20', 26550, 1.03, true);
        expect($old['centerSeconds'])->toBeGreaterThan($fresh['centerSeconds'] + 600); // aged effort, no long run, no volume
    });

    it('tracks the estimate week by week', function (): void {
        $runs = [
            ['date' => '2027-01-17', 'meters' => 10000, 'seconds' => 2450],
            ['date' => '2027-01-03', 'meters' => 10000, 'seconds' => 2600],
        ];
        $weeks = RaceEstimate::weekly($runs, '2027-01-01', '2027-01-20', 26550, 1.0, false);

        expect($weeks)->toHaveCount(4)
            ->and($weeks[0]['weekStart'])->toBe('2026-12-28')
            ->and($weeks[3]['lowSeconds'])->toBeLessThan($weeks[1]['lowSeconds']);
    });

    it('names the sessions that moved it: long runs, race pace, short weeks', function (): void {
        $runs = [['date' => '2027-01-17', 'meters' => 20000, 'seconds' => 6620], ['date' => '2027-01-14', 'meters' => 8000, 'seconds' => 2300]];
        foreach (range(0, 41, 2) as $d) { // a run every other day for six weeks, before the short week
            $runs[] = ['date' => (new DateTimeImmutable('2026-12-27'))->modify("-{$d} days")->format('Y-m-d'), 'meters' => 8000, 'seconds' => 2700];
        }
        $sessions = RaceEstimate::keySessions($runs, '2027-01-20', 26550, 8100, 1.03, true);

        expect(array_column($sessions, 'kind'))->toBe(['LONG', 'RACE_PACE', 'SHORT_WEEK', 'SHORT_WEEK']);
    });
});

it('measures how much a course slows an even effort', function (): void {
    $flat = [['d' => 0, 'e' => 100], ['d' => 10000, 'e' => 100]];
    $climb = [['d' => 0, 'e' => 100], ['d' => 5000, 'e' => 300], ['d' => 10000, 'e' => 100]];

    expect(RacePacing::courseFactor(10000, []))->toBe(1.0)
        ->and(RacePacing::courseFactor(10000, $flat))->toBe(1.0)
        ->and(RacePacing::courseFactor(10000, $climb))->toBeGreaterThan(1.0);
});
