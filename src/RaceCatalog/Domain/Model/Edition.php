<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Model;

use Cadence\RaceCatalog\Domain\Enum\RegistrationStatus;
use Cadence\RaceCatalog\Domain\Exception\InvalidListing;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use DateTimeImmutable;

/**
 * One yearly edition of a race. Identified inside its race by its year.
 * Immutable: merging another listing returns a new edition. Its events may be
 * unknown yet (a tourism listing rarely gives distances): another source fills them.
 *
 * @phpstan-type EditionSnapshot array{date: string, registration_status: string, official_url: ?string, registration_url: ?string, events: list<array{name: string, distance_meters: int, elevation_gain_meters: ?int, kind: string, start_time: ?string, price_cents: ?int}>}
 */
final class Edition
{
    /** @param list<RaceEvent> $events */
    private function __construct(
        public readonly string $date,
        public readonly RegistrationStatus $registration,
        public readonly ?string $officialUrl,
        public readonly ?string $registrationUrl,
        public readonly array $events,
    ) {
    }

    /** @param list<RaceEvent> $events */
    public static function create(string $date, RegistrationStatus $registration, ?string $officialUrl, ?string $registrationUrl, array $events): self
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw InvalidListing::because(RaceCatalogErrorCode::LISTING_DATE_INVALID, "Invalid race date \"{$date}\".");
        }
        usort($events, static fn (RaceEvent $a, RaceEvent $b): int => $a->distanceMeters <=> $b->distanceMeters);

        return new self($date, $registration, self::blankToNull($officialUrl), self::blankToNull($registrationUrl), $events);
    }

    public function year(): string
    {
        return substr($this->date, 0, 4);
    }

    public function isPastOn(string $today): bool
    {
        return $this->date < $today;
    }

    /** The newest listing wins on date and registration; it only fills the blanks elsewhere. */
    public function mergedWith(self $newer): self
    {
        $events = [];
        foreach ($this->events as $known) {
            $twin = self::twinOf($known, $newer->events);
            $events[] = $twin !== null ? $known->completedBy($twin) : $known;
        }
        foreach ($newer->events as $candidate) {
            if (self::twinOf($candidate, $this->events) === null) {
                $events[] = $candidate;
            }
        }
        usort($events, static fn (RaceEvent $a, RaceEvent $b): int => $a->distanceMeters <=> $b->distanceMeters);

        return new self(
            $newer->date,
            $newer->registration !== RegistrationStatus::UNKNOWN ? $newer->registration : $this->registration,
            $this->officialUrl ?? $newer->officialUrl,
            $newer->registrationUrl ?? $this->registrationUrl,
            $events,
        );
    }

    /** @return EditionSnapshot */
    public function toSnapshot(): array
    {
        return [
            'date' => $this->date,
            'registration_status' => $this->registration->value,
            'official_url' => $this->officialUrl,
            'registration_url' => $this->registrationUrl,
            'events' => array_map(static fn (RaceEvent $e): array => $e->toSnapshot(), $this->events),
        ];
    }

    /** @param EditionSnapshot $s */
    public static function fromSnapshot(array $s): self
    {
        return new self(
            $s['date'],
            RegistrationStatus::from($s['registration_status']),
            $s['official_url'],
            $s['registration_url'],
            array_map(static fn (array $e): RaceEvent => RaceEvent::fromSnapshot($e), $s['events']),
        );
    }

    /** @param list<RaceEvent> $events */
    private static function twinOf(RaceEvent $event, array $events): ?RaceEvent
    {
        foreach ($events as $other) {
            if ($event->isSameEventAs($other)) {
                return $other;
            }
        }

        return null;
    }

    private static function blankToNull(?string $s): ?string
    {
        return $s === null || trim($s) === '' ? null : trim($s);
    }
}
