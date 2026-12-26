<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Model;

use Cadence\RaceCatalog\Domain\Enum\RaceKind;
use Cadence\RaceCatalog\Domain\Exception\InvalidListing;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;

/** One event of an edition (the 14 km, the 28 km…). Immutable. */
final class RaceEvent
{
    /** Two events within this ratio of each other are the same event listed twice. */
    private const SAME_DISTANCE_TOLERANCE = 0.03;

    private function __construct(
        public readonly string $name,
        public readonly int $distanceMeters,
        public readonly ?int $elevationGainMeters,
        public readonly RaceKind $kind,
        public readonly ?string $startTime,
        public readonly ?int $priceCents,
    ) {
    }

    public static function create(string $name, int $distanceMeters, ?int $elevationGainMeters, RaceKind $declaredKind, ?string $startTime, ?int $priceCents): self
    {
        if ($distanceMeters <= 0) {
            throw InvalidListing::because(RaceCatalogErrorCode::EVENT_DISTANCE_INVALID, "Event \"{$name}\" has no distance.");
        }
        $label = trim($name) !== '' ? trim($name) : (round($distanceMeters / 1000, 1).' km');

        return new self($label, $distanceMeters, $elevationGainMeters, RaceKind::forEvent($declaredKind, $distanceMeters), $startTime, $priceCents);
    }

    public function isSameEventAs(self $other): bool
    {
        return abs($this->distanceMeters - $other->distanceMeters) <= $this->distanceMeters * self::SAME_DISTANCE_TOLERANCE;
    }

    /** Fills what this one does not know from another listing of the same event. */
    public function completedBy(self $other): self
    {
        return new self(
            $this->name,
            $this->distanceMeters,
            $this->elevationGainMeters ?? $other->elevationGainMeters,
            $this->kind,
            $this->startTime ?? $other->startTime,
            $this->priceCents ?? $other->priceCents,
        );
    }

    /** @return array{name: string, distance_meters: int, elevation_gain_meters: ?int, kind: string, start_time: ?string, price_cents: ?int} */
    public function toSnapshot(): array
    {
        return [
            'name' => $this->name,
            'distance_meters' => $this->distanceMeters,
            'elevation_gain_meters' => $this->elevationGainMeters,
            'kind' => $this->kind->value,
            'start_time' => $this->startTime,
            'price_cents' => $this->priceCents,
        ];
    }

    /** @param array{name: string, distance_meters: int, elevation_gain_meters: ?int, kind: string, start_time: ?string, price_cents: ?int} $s */
    public static function fromSnapshot(array $s): self
    {
        return new self($s['name'], $s['distance_meters'], $s['elevation_gain_meters'], RaceKind::from($s['kind']), $s['start_time'], $s['price_cents']);
    }
}
