<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\DataTourisme;

use Cadence\RaceCatalog\Application\Port\RaceSource;
use Illuminate\Http\Client\Factory as Http;
use RuntimeException;

/**
 * DATAtourisme — the tourism offices' national open data (Licence Ouverte),
 * published daily on data.gouv.fr as one CSV per region. Downloaded whole
 * (a few MB per region), then streamed row by row.
 */
final class DataTourismeSource implements RaceSource
{
    public const DATASET_API = 'https://www.data.gouv.fr/api/1/datasets/datatourisme-la-plateforme-nationale-des-donnees-touristiques/';

    private const USER_AGENT = 'Cadence-Trailfinder/1.0 (personal race catalogue)';

    public function __construct(private readonly Http $http)
    {
    }

    public function key(): string
    {
        return DataTourismeListingParser::SOURCE;
    }

    public function listings(array $zones): iterable
    {
        $urls = $this->regionalCsvUrls();
        foreach ($zones as $zone) {
            $url = $urls["datatourisme-reg-{$zone}.csv"] ?? throw new RuntimeException("DATAtourisme has no file for zone \"{$zone}\".");
            $file = tempnam(sys_get_temp_dir(), 'dt-');
            if ($file === false) {
                throw new RuntimeException('Cannot create a temporary file.');
            }
            try {
                $this->http->withUserAgent(self::USER_AGENT)->timeout(120)->sink($file)->get($url)->throw();
                yield from $this->rows($file);
            } finally {
                @unlink($file);
            }
        }
    }

    /** @return array<string, string> file title → download URL */
    private function regionalCsvUrls(): array
    {
        $resources = $this->http->withUserAgent(self::USER_AGENT)->timeout(30)->get(self::DATASET_API)->throw()->json('resources');
        $urls = [];
        foreach (is_array($resources) ? $resources : [] as $r) {
            if (is_array($r) && is_string($r['title'] ?? null) && is_string($r['url'] ?? null)) {
                $urls[$r['title']] = $r['url'];
            }
        }

        return $urls;
    }

    /** @return iterable<\Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput> */
    private function rows(string $file): iterable
    {
        $handle = fopen($file, 'r');
        if ($handle === false) {
            throw new RuntimeException('Cannot read the downloaded DATAtourisme file.');
        }
        try {
            $header = fgetcsv($handle, escape: '');
            if (! is_array($header)) {
                return;
            }
            $header = array_map(static fn ($h): string => trim((string) $h, "\u{FEFF} "), $header);
            while (($values = fgetcsv($handle, escape: '')) !== false) {
                if (count($values) !== count($header)) {
                    continue;
                }
                $listing = DataTourismeListingParser::parse(array_combine($header, array_map(static fn ($v): string => (string) $v, $values)));
                if ($listing !== null) {
                    yield $listing;
                }
            }
        } finally {
            fclose($handle);
        }
    }
}
