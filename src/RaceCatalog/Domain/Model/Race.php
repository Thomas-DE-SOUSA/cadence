<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Model;

use Cadence\RaceCatalog\Domain\Enum\ListingOutcome;
use Cadence\RaceCatalog\Domain\Event\EditionPublished;
use Cadence\RaceCatalog\Domain\Event\EditionRevised;
use Cadence\RaceCatalog\Domain\Event\RaceDiscovered;
use Cadence\RaceCatalog\Domain\Exception\InvalidListing;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Service\RaceName;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\RaceCatalog\Domain\ValueObject\SourceRef;
use Cadence\Shared\Domain\AggregateRoot;
use DateTimeImmutable;

/**
 * A race as a recurring thing (the Trail de la Vilaine, at Muzillac), with its
 * yearly editions. Global catalogue: not tenant-scoped. Filled by the sources.
 *
 * @phpstan-import-type EditionSnapshot from Edition
 * @phpstan-type RaceSnapshot array{id: string, name: string, normalized_name: string, city: string, department: ?string, latitude: float, longitude: float, source_refs: list<array{source: string, external_id: string}>, editions: list<EditionSnapshot>, version: int}
 */
final class Race extends AggregateRoot
{
    /**
     * @param list<SourceRef> $sourceRefs
     * @param list<Edition>   $editions
     */
    private function __construct(
        private readonly RaceId $id,
        private string $name,
        private string $city,
        private ?string $department,
        private GeoPoint $location,
        private array $sourceRefs,
        private array $editions,
        private int $version,
    ) {
    }

    public static function discover(RaceId $id, SourceRef $ref, string $name, string $city, ?string $department, GeoPoint $location, Edition $edition, DateTimeImmutable $now): self
    {
        if (trim($name) === '') {
            throw InvalidListing::because(RaceCatalogErrorCode::LISTING_NAME_MISSING, 'A race needs a name.');
        }

        $race = new self($id, trim($name), trim($city), $department, $location, [$ref], [$edition], 1);
        $race->recordEvent(new RaceDiscovered($id->value, $now, $race->name, $edition->date, $ref->source));

        return $race;
    }

    /** Folds another listing of this race (any source) into the catalogue entry. */
    public function recordListing(SourceRef $ref, Edition $listed, DateTimeImmutable $now): ListingOutcome
    {
        $before = $this->toSnapshot();
        if (! $this->isKnownAs($ref)) {
            $this->sourceRefs[] = $ref;
        }

        $index = $this->editionIndexOfYear($listed->year());
        if ($index === null) {
            $this->editions[] = $listed;
            usort($this->editions, static fn (Edition $a, Edition $b): int => $a->date <=> $b->date);
            $this->version++;
            $this->recordEvent(new EditionPublished($this->id->value, $now, $this->name, $listed->date, $ref->source));

            return ListingOutcome::EDITION_ADDED;
        }

        $editions = $this->editions;
        $editions[$index] = $editions[$index]->mergedWith($listed);
        $this->editions = array_values($editions);
        if ($this->toSnapshot() === $before) {
            return ListingOutcome::UNCHANGED;
        }

        $this->version++;
        $this->recordEvent(new EditionRevised($this->id->value, $now, $this->name, $listed->date, $ref->source));

        return ListingOutcome::REVISED;
    }

    public function isKnownAs(SourceRef $ref): bool
    {
        foreach ($this->sourceRefs as $known) {
            if ($known->equals($ref)) {
                return true;
            }
        }

        return false;
    }

    public function id(): RaceId
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function city(): string
    {
        return $this->city;
    }

    public function department(): ?string
    {
        return $this->department;
    }

    public function location(): GeoPoint
    {
        return $this->location;
    }

    /** @return list<Edition> chronological */
    public function editions(): array
    {
        return $this->editions;
    }

    /** @return RaceSnapshot */
    public function toSnapshot(): array
    {
        return [
            'id' => $this->id->value,
            'name' => $this->name,
            'normalized_name' => RaceName::normalize($this->name),
            'city' => $this->city,
            'department' => $this->department,
            'latitude' => $this->location->latitude,
            'longitude' => $this->location->longitude,
            'source_refs' => array_map(static fn (SourceRef $r): array => $r->toArray(), $this->sourceRefs),
            'editions' => array_map(static fn (Edition $e): array => $e->toSnapshot(), $this->editions),
            'version' => $this->version,
        ];
    }

    /** @param RaceSnapshot $s */
    public static function fromSnapshot(array $s): self
    {
        return new self(
            RaceId::fromString($s['id']),
            $s['name'],
            $s['city'],
            $s['department'],
            GeoPoint::fromStorage($s['latitude'], $s['longitude']),
            array_map(static fn (array $r): SourceRef => SourceRef::of($r['source'], $r['external_id']), $s['source_refs']),
            array_map(static fn (array $e): Edition => Edition::fromSnapshot($e), $s['editions']),
            $s['version'],
        );
    }

    private function editionIndexOfYear(string $year): ?int
    {
        foreach ($this->editions as $i => $edition) {
            if ($edition->year() === $year) {
                return $i;
            }
        }

        return null;
    }
}
