<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Link;

/**
 * Just enough of robots.txt: the group for our agent (else "*"), its Allow /
 * Disallow prefixes ("*" and "$" wildcards), longest match wins.
 */
final class RobotsTxt
{
    public static function allows(string $robots, string $agent, string $path): bool
    {
        $groups = [];
        $agents = [];
        $rulesStarted = false;
        foreach (preg_split('/\R/', $robots) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*$/', '', $line));
            if (! str_contains($line, ':')) {
                continue;
            }
            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);
            if ($field === 'user-agent') {
                if ($rulesStarted) {
                    $agents = [];
                    $rulesStarted = false;
                }
                $agents[] = strtolower($value);
                foreach ($agents as $a) {
                    $groups[$a] ??= [];
                }
            } elseif ($field === 'allow' || $field === 'disallow') {
                $rulesStarted = true;
                foreach ($agents as $a) {
                    $groups[$a][] = [$field === 'allow', $value];
                }
            }
        }

        $agent = strtolower($agent);
        $rules = null;
        foreach ($groups as $name => $groupRules) {
            if ($name !== '*' && str_contains($agent, $name)) {
                $rules = $groupRules;
            }
        }
        $rules ??= $groups['*'] ?? [];

        $best = null;
        foreach ($rules as [$allow, $pattern]) {
            if ($pattern === '') {
                continue;
            }
            $regex = '#^'.str_replace(['\*', '\$'], ['.*', '$'], preg_quote($pattern, '#')).'#';
            if (preg_match($regex, $path) === 1 && ($best === null || strlen($pattern) > strlen($best[1]) || (strlen($pattern) === strlen($best[1]) && $allow))) {
                $best = [$allow, $pattern];
            }
        }

        return $best === null || $best[0];
    }
}
