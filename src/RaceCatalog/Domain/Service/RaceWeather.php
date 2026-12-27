<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Service;

/**
 * The weather to expect on race day: the forecast when close enough, otherwise
 * the normals at that date (past years, ± 3 days), and what it means for the race. Pure.
 *
 * @phpstan-type Day array{date: string, tMax: ?float, tMin: ?float, rainMm: ?float, wind: ?float}
 * @phpstan-type Normal array{tMax: float, tMin: float, rainChance: int, wind: float, years: int}
 * @phpstan-type Forecast array{tMax: float, tMin: float, rainMm: float, rainChance: ?int, wind: float}
 */
final class RaceWeather
{
    public const FORECAST_DAYS = 15;

    private const WINDOW_DAYS = 3;

    /**
     * Normals for every day of the year, from a daily history.
     *
     * @param list<Day> $history
     *
     * @return array<string, Normal> keyed by MM-DD
     */
    public static function normals(array $history): array
    {
        $byDay = [];
        foreach ($history as $d) {
            if ($d['tMax'] === null || $d['tMin'] === null) {
                continue;
            }
            $byDay[substr($d['date'], 5)][] = $d;
        }
        $normals = [];
        $base = new \DateTimeImmutable('2024-01-01'); // a leap year: every MM-DD
        for ($i = 0; $i < 366; ++$i) {
            $day = $base->modify("+{$i} days");
            $days = [];
            for ($k = -self::WINDOW_DAYS; $k <= self::WINDOW_DAYS; ++$k) {
                array_push($days, ...($byDay[$day->modify("{$k} days")->format('m-d')] ?? []));
            }
            if ($days === []) {
                continue;
            }
            $n = count($days);
            $normals[$day->format('m-d')] = [
                'tMax' => round(array_sum(array_column($days, 'tMax')) / $n, 1),
                'tMin' => round(array_sum(array_column($days, 'tMin')) / $n, 1),
                'rainChance' => (int) round(100 * count(array_filter($days, static fn (array $d): bool => ($d['rainMm'] ?? 0) >= 1.0)) / $n),
                'wind' => round(array_sum(array_map(static fn (array $d): float => $d['wind'] ?? 0.0, $days)) / $n, 1),
                'years' => count(array_unique(array_map(static fn (array $d): string => substr($d['date'], 0, 4), $days))),
            ];
        }

        return $normals;
    }

    public static function forecastable(string $raceDate, string $today): bool
    {
        $days = (int) (new \DateTimeImmutable($today))->diff(new \DateTimeImmutable($raceDate))->format('%r%a');

        return $days >= 0 && $days < self::FORECAST_DAYS;
    }

    /**
     * What the weather means for the race, in French for the athlete.
     *
     * @return list<string>
     */
    public static function advice(float $tMax, float $tMin, int $rainChance, float $wind): array
    {
        $tips = [];
        if ($tMax >= 25) {
            $tips[] = 'Chaud : bois avant d\'avoir soif, casquette, et pars plus prudemment que l\'allure visée.';
        } elseif ($tMax >= 20) {
            $tips[] = 'Doux à chaud : prévois de quoi boire, l\'allure souffre au-delà de 20 °C.';
        }
        if ($tMin <= 3) {
            $tips[] = 'Froid au départ : couches à enlever, gants et bonnet, échauffement plus long.';
        }
        if ($rainChance >= 50) {
            $tips[] = 'Pluie probable : chaussures qui accrochent, vêtement de pluie léger, anti-frottement.';
        }
        if ($wind >= 30) {
            $tips[] = 'Venteux : abrite-toi dans un groupe face au vent.';
        }

        return $tips;
    }
}
