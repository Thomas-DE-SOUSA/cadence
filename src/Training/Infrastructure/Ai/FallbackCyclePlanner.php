<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure\Ai;

use Cadence\Training\Domain\Port\CyclePlanner;
use Cadence\Training\Domain\ValueObject\PlannedCycle;
use Cadence\Training\Domain\ValueObject\PlannerContext;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Plans with the first planner; when it cannot answer, with the second. */
final class FallbackCyclePlanner implements CyclePlanner
{
    public function __construct(private readonly CyclePlanner $first, private readonly CyclePlanner $second)
    {
    }

    public function plan(PlannerContext $context): PlannedCycle
    {
        try {
            return $this->first->plan($context);
        } catch (RuntimeException $e) {
            Log::warning('Cycle planner fell back: '.$e->getMessage());

            return $this->second->plan($context);
        }
    }
}
