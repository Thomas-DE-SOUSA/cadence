<?php

declare(strict_types=1);

namespace Cadence\Training\Domain\ValueObject;

use Cadence\Training\Domain\Exception\InvalidProgram;
use Cadence\Training\Domain\Exception\ProgramErrorCode;

/**
 * How the runner shaped the race plan ("Plan de course"): paces fixed by hand
 * on some kilometres, markers on the course (aid stations, gels, watch-outs),
 * the start time, the expected ground and wind, and how often to take a gel.
 * The target time itself is the program's race-time objective.
 *
 * @phpstan-type Marker array{id: string, at_meters: int, kind: string, label: string}
 * @phpstan-type RacePlanSnapshot array{locks: array<int, int>, markers: list<Marker>, start_time: string|null, mud: int, wind: int, gel_every_minutes: int}
 */
final class RacePlanSettings
{
    public const MARKER_KINDS = ['AID', 'GEL', 'WATCH'];

    private const MAX_MARKERS = 30;

    /**
     * @param array<int, int> $locks kilometre start (m) → pace (s/km)
     * @param list<Marker> $markers
     */
    private function __construct(
        public readonly array $locks,
        public readonly array $markers,
        public readonly ?string $startTime,
        public readonly int $mud,
        public readonly int $wind,
        public readonly int $gelEveryMinutes,
    ) {
    }

    public static function default(): self
    {
        return new self([], [], null, 0, 0, 40);
    }

    /**
     * @param array<int, int> $locks
     * @param list<Marker> $markers
     */
    public static function of(array $locks, array $markers, ?string $startTime, int $mud, int $wind, int $gelEveryMinutes): self
    {
        foreach ($locks as $from => $pace) {
            if ($from < 0 || $from % 1000 !== 0 || $pace < 120 || $pace > 1200) {
                self::invalid('A fixed pace sits on a kilometre and lies between 2:00 and 20:00 per km.');
            }
        }
        if (count($markers) > self::MAX_MARKERS) {
            self::invalid('Too many markers.');
        }
        foreach ($markers as $m) {
            if ($m['at_meters'] <= 0 || ! in_array($m['kind'], self::MARKER_KINDS, true) || trim($m['label']) === '' || mb_strlen($m['label']) > 80 || $m['id'] === '') {
                self::invalid('A marker needs a place on the course, a kind and a short label.');
            }
        }
        if ($startTime !== null && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $startTime) !== 1) {
            self::invalid('The start time reads HH:MM.');
        }
        if ($mud < 0 || $mud > 2 || $wind < 0 || $wind > 1) {
            self::invalid('Unknown race-day conditions.');
        }
        if ($gelEveryMinutes !== 0 && ($gelEveryMinutes < 15 || $gelEveryMinutes > 90)) {
            self::invalid('A gel comes every 15 to 90 minutes, or not at all.');
        }
        ksort($locks);
        usort($markers, static fn (array $a, array $b): int => $a['at_meters'] <=> $b['at_meters']);

        return new self($locks, array_map(static fn (array $m): array => [...$m, 'label' => trim($m['label'])], $markers), $startTime, $mud, $wind, $gelEveryMinutes);
    }

    /** @return RacePlanSnapshot */
    public function toSnapshot(): array
    {
        return [
            'locks' => $this->locks,
            'markers' => $this->markers,
            'start_time' => $this->startTime,
            'mud' => $this->mud,
            'wind' => $this->wind,
            'gel_every_minutes' => $this->gelEveryMinutes,
        ];
    }

    /** @param RacePlanSnapshot $s */
    public static function fromSnapshot(array $s): self
    {
        return new self($s['locks'], $s['markers'], $s['start_time'], $s['mud'], $s['wind'], $s['gel_every_minutes']);
    }

    private static function invalid(string $message): never
    {
        throw new InvalidProgram(ProgramErrorCode::RACE_PLAN_INVALID, $message);
    }
}
