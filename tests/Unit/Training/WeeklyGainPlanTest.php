<?php

declare(strict_types=1);

use Cadence\Training\Domain\Service\WeeklyGainPlan;

describe('Rule: the weekly D+ rises to the peak, then tapers before the race', function (): void {
    it('starts at half the peak, holds it two weeks before the taper, then 60 % and 30 % race week', function (): void {
        // 8 weeks: Mon 4 Jan → race Sun 28 Feb 2027 (week of Mon 22 Feb).
        $plan = WeeklyGainPlan::of('2027-01-06', '2027-02-28', 1800);

        expect(array_column($plan, 'weekStart'))->toBe(['2027-01-04', '2027-01-11', '2027-01-18', '2027-01-25', '2027-02-01', '2027-02-08', '2027-02-15', '2027-02-22'])
            ->and(array_column($plan, 'target'))->toBe([900, 1150, 1350, 1600, 1800, 1800, 1100, 550]);
    });

    it('keeps a short preparation to the peak and the taper', function (): void {
        expect(array_column(WeeklyGainPlan::of('2027-02-15', '2027-02-28', 1000), 'target'))->toBe([600, 300])
            ->and(array_column(WeeklyGainPlan::of('2027-02-08', '2027-02-28', 1000), 'target'))->toBe([1000, 600, 300]);
    });

    it('has nothing to plan after the race or without a peak', function (): void {
        expect(WeeklyGainPlan::of('2027-03-01', '2027-02-28', 1000))->toBe([])
            ->and(WeeklyGainPlan::of('2027-01-04', '2027-02-28', 0))->toBe([]);
    });
});
