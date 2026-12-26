<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Request;

use Cadence\RaceCatalog\Application\UseCase\SearchRaces\SearchRacesInput;
use Illuminate\Foundation\Http\FormRequest;

final class SearchRacesRequest extends FormRequest
{
    public const DEFAULT_RADIUS_KM = 30;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'place' => ['nullable', 'string', 'max:200'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lon'],
            'lon' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'radius' => ['nullable', 'integer', 'between:1,300'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'min' => ['nullable', 'integer', 'min:0', 'max:300'],
            'max' => ['nullable', 'integer', 'min:0', 'max:300'],
            'dplus' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'kinds' => ['nullable', 'string', 'max:40'],
            'open' => ['nullable', 'boolean'],
            'past' => ['nullable', 'boolean'],
        ];
    }

    public function hasOrigin(): bool
    {
        return $this->filled('lat') && $this->filled('lon');
    }

    /** @return list<string> */
    public function kinds(): array
    {
        return array_values(array_filter(explode(',', (string) $this->input('kinds', ''))));
    }

    public function toInput(): SearchRacesInput
    {
        return new SearchRacesInput(
            latitude: (float) $this->input('lat'),
            longitude: (float) $this->input('lon'),
            radiusKm: $this->integer('radius', self::DEFAULT_RADIUS_KM),
            from: $this->filled('from') ? (string) $this->input('from') : null,
            to: $this->filled('to') ? (string) $this->input('to') : null,
            minDistanceKm: $this->filled('min') ? $this->integer('min') : null,
            maxDistanceKm: $this->filled('max') ? $this->integer('max') : null,
            maxElevationGain: $this->filled('dplus') ? $this->integer('dplus') : null,
            kinds: $this->kinds(),
            openOnly: $this->boolean('open'),
            includePast: $this->boolean('past'),
            query: $this->filled('q') ? (string) $this->input('q') : null,
        );
    }

    /** @return array<string, mixed> RaceSearchCriteria, as the screen holds it */
    public function criteria(): array
    {
        return [
            'query' => (string) $this->input('q', ''),
            'originLabel' => (string) $this->input('place', ''),
            'radiusKm' => $this->integer('radius', self::DEFAULT_RADIUS_KM),
            'from' => $this->input('from'),
            'to' => $this->input('to'),
            'minDistanceKm' => $this->filled('min') ? $this->integer('min') : null,
            'maxDistanceKm' => $this->filled('max') ? $this->integer('max') : null,
            'maxElevationGain' => $this->filled('dplus') ? $this->integer('dplus') : null,
            'kinds' => $this->kinds(),
            'openOnly' => $this->boolean('open'),
            'includePast' => $this->boolean('past'),
        ];
    }
}
