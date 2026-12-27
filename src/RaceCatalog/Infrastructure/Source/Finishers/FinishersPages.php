<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\Finishers;

/**
 * Reads Finishers pages (Next.js: data in __NEXT_DATA__). Used for discovery
 * only — which races exist and where their official site is; never for the
 * race's details, which come from the official site.
 *
 * @phpstan-type Candidate array{path: string, name: string, date: string, city: string, department: string}
 */
final class FinishersPages
{
    private const RUNNING = ['road', 'trail', 'cross'];

    /** @return list<string> the region page's department pages */
    public static function departmentPaths(string $html, string $regionPath): array
    {
        // Departments are the first level below the region (some, like Paris, only appear through their towns' pages).
        preg_match_all('#'.preg_quote($regionPath, '#').'/([a-z-]+)#', $html, $m);
        $departments = array_unique(array_filter($m[1], static fn (string $d): bool => $d !== 'lieux'));

        return array_values(array_map(static fn (string $d): string => "{$regionPath}/{$d}", $departments));
    }

    /**
     * Upcoming running races of a department page.
     *
     * @return list<Candidate>
     */
    public static function candidates(string $html, string $today): array
    {
        $months = self::data($html)['calendarSection']['events'] ?? [];
        $found = [];
        foreach (is_array($months) ? $months : [] as $events) {
            foreach (is_array($events) ? $events : [] as $e) {
                if (! is_array($e) || ! isset($e['href'], $e['name'], $e['date'], $e['city'], $e['citySuffix'])) {
                    continue;
                }
                $running = array_intersect(is_array($e['disciplines'] ?? null) ? $e['disciplines'] : [], self::RUNNING) !== [];
                if (! $running || ($e['status'] ?? '') === 'cancelled' || (string) $e['date'] < $today) {
                    continue;
                }
                $found[] = [
                    'path' => (string) $e['href'],
                    'name' => trim((string) $e['name']),
                    'date' => substr((string) $e['date'], 0, 10),
                    'city' => trim((string) $e['city']),
                    'department' => (string) $e['citySuffix'],
                ];
            }
        }

        return $found;
    }

    /** The race's own site (else its registration page), unwrapped from Finishers' redirect. */
    public static function officialUrl(string $html): ?string
    {
        $links = self::data($html)['event']['links'] ?? [];
        foreach (['website', 'registration'] as $kind) {
            $link = is_array($links) ? ($links[$kind] ?? null) : null;
            if (! is_string($link) || $link === '') {
                continue;
            }
            if (str_starts_with($link, '/external?')) {
                parse_str((string) parse_url($link, PHP_URL_QUERY), $q);
                $link = is_string($q['url'] ?? null) ? $q['url'] : '';
            }
            if (preg_match('#^https?://#i', $link) === 1) {
                return $link;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private static function data(string $html): array
    {
        if (preg_match('#<script id="__NEXT_DATA__"[^>]*>(.*?)</script>#s', $html, $m) !== 1) {
            return [];
        }
        $props = json_decode($m[1], true)['props']['pageProps'] ?? null;

        return is_array($props) ? $props : [];
    }
}
