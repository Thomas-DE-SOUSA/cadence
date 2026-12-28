<?php

declare(strict_types=1);

namespace Cadence\Training\Domain\ValueObject;

/**
 * The course of the program's target race, as the race catalogue knows it:
 * the event's distance and D+, and its elevation profile when a GPX was added.
 *
 * @phpstan-type ProfilePoint array{d: int, e: int, lat?: float, lon?: float}
 */
final class RaceCourse
{
    /** @param list<ProfilePoint> $profile metres from the start → elevation, in course order; empty without a GPX */
    public function __construct(
        public readonly string $raceName,
        public readonly string $eventName,
        public readonly int $distanceMeters,
        public readonly ?int $elevationGainMeters,
        public readonly bool $trail,
        public readonly array $profile = [],
        /** The catalogued race and edition date, for its race-day weather. */
        public readonly ?string $raceId = null,
        public readonly ?string $raceDate = null,
    ) {
    }
}
