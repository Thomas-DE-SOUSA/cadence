<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Infrastructure\Source\AiElevationGains;
use Cadence\Shared\Infrastructure\Ai\AnthropicClient;
use Illuminate\Support\Facades\Http;

function aiGains(string $key = 'test-key'): AiElevationGains
{
    return new AiElevationGains(new AnthropicClient($key), app('cache.store'));
}

function claudeSays(array $events): void
{
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => json_encode(['events' => $events])]]])]);
}

const FREE_TEXT = 'Le grand parcours grimpe 700 mètres au total, le petit seulement la moitié. Dénivelé : ça pique !';

describe('The AI safety net for D+', function (): void {
    it('fills only the events the patterns missed, with plausible figures', function (): void {
        claudeSays([['distance_km' => 30, 'elevation_gain_m' => 700], ['distance_km' => 15, 'elevation_gain_m' => 350], ['distance_km' => 8, 'elevation_gain_m' => 5000]]);

        expect(aiGains()->completed(FREE_TEXT, [8000, 15000, 30000], [30000 => 720]))->toBe([15000 => 350, 30000 => 720]);
    });

    it('asks once per text, then reads its cache', function (): void {
        claudeSays([['distance_km' => 30, 'elevation_gain_m' => 700]]);

        aiGains()->completed(FREE_TEXT, [30000], []);
        aiGains()->completed(FREE_TEXT, [30000], []);

        Http::assertSentCount(1);
    });

    it('stays quiet when nothing is missing or the text never talks about D+', function (): void {
        Http::fake();

        expect(aiGains()->completed(FREE_TEXT, [30000], [30000 => 700]))->toBe([30000 => 700])
            ->and(aiGains()->completed('Un 10 km tout plat au bord du canal.', [10000], []))->toBe([]);
        Http::assertNothingSent();
    });

    it('never breaks the sync: no key or an error gives nothing more', function (): void {
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'invalid x-api-key']], 401)]);

        expect(aiGains('')->completed(FREE_TEXT, [30000], []))->toBe([])
            ->and(aiGains()->completed(FREE_TEXT.' ', [30000], []))->toBe([]);
    });
});
