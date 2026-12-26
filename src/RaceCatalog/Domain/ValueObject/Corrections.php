<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\ValueObject;

use Cadence\RaceCatalog\Domain\Exception\CorrectionRejected;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\RaceEvent;

/**
 * What was corrected by hand on a race, kept so the sync can never undo it:
 * race fields (name, city + its position) and, per edition year, the date, the
 * links and the events (as a whole).
 *
 * @phpstan-type EventSnapshot array{name: string, distance_meters: int, elevation_gain_meters: ?int, kind: string, start_time: ?string, price_cents: ?int}
 * @phpstan-type EditionFields array{date?: string, official_url?: ?string, registration_url?: ?string, events?: list<EventSnapshot>}
 * @phpstan-type CorrectionsSnapshot array{race: array{name?: string, city?: string, latitude?: float, longitude?: float}, editions: array<string, EditionFields>}
 */
final class Corrections
{
    public const EDITION_FIELDS = ['date', 'official_url', 'registration_url', 'events'];

    /**
     * @param array{name?: string, city?: string, latitude?: float, longitude?: float} $race
     * @param array<string, EditionFields>                                             $editions keyed by year
     */
    private function __construct(private readonly array $race, private readonly array $editions)
    {
    }

    public static function none(): self
    {
        return new self([], []);
    }

    /**
     * Adds corrections. Edition fields are validated here; an empty edition field
     * list is allowed (only race fields corrected).
     *
     * @param array{name?: string, city?: string}                                                                           $race
     * @param array{date?: string, official_url?: ?string, registration_url?: ?string, events?: list<RaceEvent>} $edition
     */
    public function with(array $race, ?GeoPoint $location, string $year, array $edition): self
    {
        $r = $this->race;
        if (array_key_exists('name', $race)) {
            if (trim($race['name']) === '') {
                throw CorrectionRejected::because(RaceCatalogErrorCode::CORRECTION_INVALID, 'A race needs a name.');
            }
            $r['name'] = trim($race['name']);
        }
        if (array_key_exists('city', $race) && $location !== null) {
            $r['city'] = trim($race['city']);
            $r['latitude'] = $location->latitude;
            $r['longitude'] = $location->longitude;
        }

        $e = $this->editions[$year] ?? [];
        if (array_key_exists('date', $edition)) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $edition['date']);
            if ($date === false || $date->format('Y-m-d') !== $edition['date'] || $date->format('Y') !== $year) {
                throw CorrectionRejected::because(RaceCatalogErrorCode::CORRECTION_INVALID, "The {$year} edition must stay in {$year}.");
            }
            $e['date'] = $edition['date'];
        }
        foreach (['official_url', 'registration_url'] as $link) {
            if (array_key_exists($link, $edition)) {
                $url = $edition[$link] === null || trim($edition[$link]) === '' ? null : trim($edition[$link]);
                if ($url !== null && preg_match('#^https?://[^\s]+\.[^\s]+$#i', $url) !== 1) {
                    throw CorrectionRejected::because(RaceCatalogErrorCode::CORRECTION_INVALID, "\"{$url}\" is not a web address.");
                }
                $e[$link] = $url;
            }
        }
        if (array_key_exists('events', $edition)) {
            $e['events'] = array_map(static fn (RaceEvent $ev): array => $ev->toSnapshot(), $edition['events']);
        }
        $editions = $this->editions;
        if ($e !== []) {
            $editions[$year] = $e;
        }

        return new self($r, $editions);
    }

    public function name(string $fromSources): string
    {
        return $this->race['name'] ?? $fromSources;
    }

    public function city(string $fromSources): string
    {
        return $this->race['city'] ?? $fromSources;
    }

    public function location(GeoPoint $fromSources): GeoPoint
    {
        return isset($this->race['latitude'], $this->race['longitude']) ? GeoPoint::fromStorage($this->race['latitude'], $this->race['longitude']) : $fromSources;
    }

    /** The edition as corrected: corrected fields win, the rest is the sources'. */
    public function applyTo(Edition $edition): Edition
    {
        $c = $this->editions[$edition->year()] ?? [];
        if ($c === []) {
            return $edition;
        }

        return Edition::create(
            $c['date'] ?? $edition->date,
            $edition->registration,
            array_key_exists('official_url', $c) ? $c['official_url'] : $edition->officialUrl,
            array_key_exists('registration_url', $c) ? $c['registration_url'] : $edition->registrationUrl,
            isset($c['events']) ? array_map(static fn (array $ev): RaceEvent => RaceEvent::fromSnapshot($ev), $c['events']) : $edition->events,
        );
    }

    /** @return list<string> the fields locked for an edition: race fields + that year's */
    public function lockedFields(string $year): array
    {
        $race = array_values(array_intersect(['name', 'city'], array_keys($this->race)));

        return [...$race, ...array_keys($this->editions[$year] ?? [])];
    }

    /** @return CorrectionsSnapshot */
    public function toSnapshot(): array
    {
        return ['race' => $this->race, 'editions' => $this->editions];
    }

    /** @param CorrectionsSnapshot|null $s */
    public static function fromSnapshot(?array $s): self
    {
        return $s === null ? self::none() : new self($s['race'], $s['editions']);
    }
}
