<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source;

use Cadence\Shared\Infrastructure\Ai\AnthropicClient;
use Illuminate\Contracts\Cache\Repository as Cache;
use Throwable;

/**
 * Safety net behind {@see RaceText::elevationGains()}: when a description talks
 * about D+ but the patterns did not find it for every event, Claude (Haiku)
 * reads it. Answers are cached by text, so a page is paid for once until it
 * changes; any failure gives nothing (the sync never fails on it).
 */
final class AiElevationGains
{
    private const TTL_SECONDS = 60 * 60 * 24 * 120;

    private const MAX_CHARS = 12_000;

    private const SYSTEM = <<<'TXT'
        You read a French race description and give the total positive elevation gain (D+, "dénivelé positif") of each listed event.
        Only figures written in the text. When the D+ is given per lap, multiply by that event's laps if the text says how many. When an event's D+ is not written, answer 0. Never estimate from the terrain.
        TXT;

    public function __construct(private readonly AnthropicClient $client, private readonly Cache $cache)
    {
    }

    /**
     * @param list<int>       $distances the events' distances in metres
     * @param array<int, int> $known     D+ already read by the patterns (kept; only the others are asked)
     *
     * @return array<int, int> distance → D+ (the known ones plus what the AI found)
     */
    public function completed(string $text, array $distances, array $known): array
    {
        $missing = array_values(array_diff($distances, array_keys($known)));
        if ($missing === [] || preg_match('/D\+|d[ée]nivel/iu', $text) !== 1) {
            return $known;
        }
        $text = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, self::MAX_CHARS);
        /** @var array<int, int> $found */
        $found = $this->cache->remember('ai-gains:'.sha1($text.'|'.implode(',', $distances)), self::TTL_SECONDS, fn (): array => $this->ask($text, $distances));

        foreach ($missing as $d) {
            $gain = $found[$d] ?? 0;
            if ($gain >= 10 && $gain <= $d / 1000 * 150) {
                $known[$d] = $gain;
            }
        }
        ksort($known);

        return $known;
    }

    /**
     * @param list<int> $distances
     *
     * @return array<int, int>
     */
    private function ask(string $text, array $distances): array
    {
        $listed = implode(', ', array_map(static fn (int $d): string => rtrim(rtrim(number_format($d / 1000, 3, '.', ''), '0'), '.').' km', $distances));
        try {
            $json = $this->client->completeJson(self::SYSTEM, "Events: {$listed}\n\n<description>\n{$text}\n</description>", [
                'type' => 'object',
                'properties' => ['events' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'properties' => ['distance_km' => ['type' => 'number'], 'elevation_gain_m' => ['type' => 'integer']],
                    'required' => ['distance_km', 'elevation_gain_m'],
                    'additionalProperties' => false,
                ]]],
                'required' => ['events'],
                'additionalProperties' => false,
            ], 512);
        } catch (Throwable) {
            return [];
        }
        /** @var array{events?: list<array{distance_km?: float|int, elevation_gain_m?: int}>}|null $r */
        $r = json_decode($json, true);
        $found = [];
        foreach ($r['events'] ?? [] as $e) {
            $meters = (int) round((float) ($e['distance_km'] ?? 0) * 1000);
            foreach ($distances as $d) {
                if (abs($d - $meters) <= $d * 0.03) {
                    $found[$d] = (int) ($e['elevation_gain_m'] ?? 0);
                }
            }
        }

        return $found;
    }
}
