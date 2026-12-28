<?php

declare(strict_types=1);

use Cadence\Training\Domain\Service\RacePacing;

describe('Domain: a pacing plan for a target time', function (): void {
    it('cuts the race in kilometres that end exactly on the target', function (): void {
        $plan = RacePacing::plan(26550, 8100);

        expect($plan)->toHaveCount(27)
            ->and($plan[26]['elapsedSeconds'])->toBe(8100)
            ->and($plan[26]['toMeters'])->toBe(26550)
            ->and($plan[0]['note'])->toBe('Départ retenu')
            ->and($plan[0]['paceSecondsPerKm'])->toBeGreaterThan($plan[10]['paceSecondsPerKm'])
            ->and($plan[25]['paceSecondsPerKm'])->toBeLessThan($plan[10]['paceSecondsPerKm']);
    });

    it('slows the climbs and speeds the descents of the course', function (): void {
        $profile = [['d' => 0, 'e' => 100], ['d' => 5000, 'e' => 100], ['d' => 6000, 'e' => 160], ['d' => 7000, 'e' => 100], ['d' => 10000, 'e' => 100]];
        $plan = RacePacing::plan(10000, 3000, $profile);

        expect($plan[5]['gainMeters'])->toBe(60)
            ->and($plan[5]['paceSecondsPerKm'])->toBeGreaterThan($plan[4]['paceSecondsPerKm'] + 20)
            ->and($plan[6]['paceSecondsPerKm'])->toBeLessThan($plan[4]['paceSecondsPerKm'])
            ->and($plan[5]['note'])->toContain('Montée');
    });

    it('can be read by longer slices', function (): void {
        $plan = RacePacing::plan(26550, 8100, [], 5000);

        expect(array_column($plan, 'toMeters'))->toBe([5000, 10000, 15000, 20000, 25000, 26550])
            ->and($plan[5]['elapsedSeconds'])->toBe(8100);
    });
});
