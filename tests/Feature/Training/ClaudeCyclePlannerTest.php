<?php

declare(strict_types=1);

use Cadence\Training\Domain\Port\CyclePlanner;
use Cadence\Training\Domain\ValueObject\PlannerContext;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

function plannerContext(): PlannerContext
{
    return new PlannerContext('Trail 30 km', 'Trail de Lorette', '2027-03-21', '2027-01-04', 1, 'En forme', '', 'Premier cycle.');
}

$plan = ['name' => 'C1 Base', 'focus' => 'Construire le foncier', 'sessions' => [
    ['dayOffset' => 0, 'type' => 'EASY', 'title' => 'Footing', 'description' => 'Facile', 'targetDistanceMeters' => 8000, 'targetDurationSeconds' => null, 'targetPaceSecondsPerKm' => 330,
        'steps' => [['label' => 'Footing', 'repeat' => 1, 'distanceMeters' => 8000, 'durationSeconds' => null, 'paceSecondsPerKm' => 330, 'recoverySeconds' => null, 'note' => '']]],
]];

beforeEach(function (): void {
    config(['services.anthropic.key' => 'test-key', 'services.gemini.key' => 'test-key']);
});

describe('Infrastructure: training cycles are planned by Claude, Gemini as a fallback', function () use ($plan): void {
    it('asks Claude Sonnet for a plan in the expected shape', function () use ($plan): void {
        Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode($plan)]]])]);

        $cycle = app(CyclePlanner::class)->plan(plannerContext());

        expect($cycle->name)->toBe('C1 Base')->and($cycle->sessions[0]->steps[0]->paceSecondsPerKm)->toBe(330);
        Http::assertSent(fn (HttpRequest $r): bool => $r['model'] === 'claude-sonnet-5-5'
            && $r['output_config']['format']['type'] === 'json_schema'
            && $r['output_config']['effort'] === 'medium'
            && $r['fallbacks'] === 'default'
            && $r->hasHeader('anthropic-beta', 'server-side-fallback-2026-07-01'));
    });

    it('falls back on Gemini when Claude cannot answer', function () use ($plan): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(['error' => ['message' => 'invalid x-api-key']], 401),
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($plan)]]]]]]),
        ]);

        expect(app(CyclePlanner::class)->plan(plannerContext())->name)->toBe('C1 Base');
    });
});
