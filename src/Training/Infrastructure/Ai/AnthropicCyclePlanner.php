<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure\Ai;

use Cadence\Shared\Infrastructure\Ai\AnthropicClient;
use Cadence\Training\Domain\Port\CyclePlanner;
use Cadence\Training\Domain\ValueObject\PlannedCycle;
use Cadence\Training\Domain\ValueObject\PlannerContext;
use RuntimeException;

/**
 * Designs a training cycle with Claude: structured outputs guarantee the
 * plan's shape, so the answer is always parseable.
 */
final class AnthropicCyclePlanner implements CyclePlanner
{
    public function __construct(private readonly AnthropicClient $client)
    {
    }

    public function plan(PlannerContext $context): PlannedCycle
    {
        $decoded = json_decode($this->client->completeJson(CyclePlanFormat::SYSTEM, CyclePlanFormat::prompt($context), CyclePlanFormat::schema(), 32000), true);
        if (! is_array($decoded)) {
            throw new RuntimeException("L'IA n'a pas renvoyé de plan valide.");
        }

        return CyclePlanFormat::toPlannedCycle($decoded);
    }
}
