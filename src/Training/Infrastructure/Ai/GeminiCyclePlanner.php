<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure\Ai;

use Cadence\Shared\Infrastructure\Ai\GeminiClient;
use Cadence\Training\Domain\Port\CyclePlanner;
use Cadence\Training\Domain\ValueObject\PlannedCycle;
use Cadence\Training\Domain\ValueObject\PlannerContext;
use RuntimeException;

/**
 * Designs a training cycle with Gemini (free tier) — now the fallback when
 * Claude cannot answer. Same prompt and shape as {@see CyclePlanFormat}.
 */
final class GeminiCyclePlanner implements CyclePlanner
{
    public function __construct(private readonly GeminiClient $client)
    {
    }

    public function plan(PlannerContext $context): PlannedCycle
    {
        $text = $this->client->complete(
            CyclePlanFormat::SYSTEM,
            CyclePlanFormat::prompt($context),
            ['responseMimeType' => 'application/json', 'maxOutputTokens' => 16384],
        );
        $clean = (string) preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text));
        $decoded = json_decode(trim($clean), true);
        if (! is_array($decoded)) {
            throw new RuntimeException("L'IA n'a pas renvoyé de plan valide.");
        }

        return CyclePlanFormat::toPlannedCycle($decoded);
    }
}
