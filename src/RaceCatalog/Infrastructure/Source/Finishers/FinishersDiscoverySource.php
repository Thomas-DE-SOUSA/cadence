<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\Finishers;

use Cadence\RaceCatalog\Application\Port\RaceSource;
use Cadence\RaceCatalog\Application\UseCase\AddRaceByLink\AnalyseRacePageUseCase;
use Cadence\RaceCatalog\Domain\Exception\LinkRejected;
use Cadence\RaceCatalog\Domain\Model\Race;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\Service\RaceName;
use Cadence\RaceCatalog\Infrastructure\Http\Controller\AddRaceByLinkController;
use Cadence\Shared\Clock\Clock;
use Illuminate\Http\Client\Factory as Http;
use Throwable;

/**
 * Discovery through an aggregator (Finishers): its department calendars say
 * which races exist; a race the catalogue does not know is then read on its
 * OFFICIAL site, as "Ajouter par lien" does — so the details are first-hand.
 * Finishers is only used to find races and their official link (robots.txt
 * allows these pages). A few lookups per night, paced.
 *
 * @phpstan-import-type Candidate from FinishersPages
 */
final class FinishersDiscoverySource implements RaceSource
{
    public const KEY = 'FINISHERS';

    public const BASE = 'https://www.finishers.com';

    private const REGIONS = [
        'ara' => 'auvergne-rhone-alpes', 'bfc' => 'bourgogne-franche-comte', 'bre' => 'bretagne', 'cvl' => 'centre-val-de-loire',
        'cor' => 'corse', 'gde' => 'grand-est', 'hdf' => 'hauts-de-france', 'idf' => 'ile-de-france', 'nor' => 'normandie',
        'naq' => 'nouvelle-aquitaine', 'occ' => 'occitanie', 'pdl' => 'pays-de-la-loire', 'pac' => 'provence-alpes-cote-dazur',
    ];

    public function __construct(
        private readonly Http $http,
        private readonly AnalyseRacePageUseCase $analyse,
        private readonly RaceRepository $races,
        private readonly DiscoveryLog $log,
        private readonly Clock $clock,
        private readonly int $pauseMs = 3000,
        private readonly int $perNight = 40,
    ) {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function listings(array $zones): iterable
    {
        $now = $this->clock->now();
        $today = $now->format('Y-m-d');
        $known = $this->races->all();
        $looked = 0;
        foreach ($zones as $zone) {
            $region = '/ou-courir/europe/france/'.(self::REGIONS[$zone] ?? '');
            if (! isset(self::REGIONS[$zone])) {
                continue;
            }
            foreach (FinishersPages::departmentPaths($this->get($region), $region) as $department) {
                foreach (FinishersPages::candidates($this->get($department), $today) as $c) {
                    if ($looked >= $this->perNight || self::isKnown($c, $known) || ! $this->log->isDue($c['path'], $now)) {
                        continue;
                    }
                    ++$looked;
                    $listing = $this->lookUp($c);
                    if ($listing !== null) {
                        yield $listing;
                    }
                }
            }
        }
    }

    /** @param Candidate $c */
    private function lookUp(array $c): ?\Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput
    {
        $now = $this->clock->now();
        $official = null;
        try {
            $official = FinishersPages::officialUrl($this->get($c['path']));
            if ($official === null) {
                $this->log->record($c, 'NO_WEBSITE', null, 'Pas de site officiel connu.', $now);

                return null;
            }
            $draft = $this->analyse->execute($official);
            if ($draft->duplicateOf !== null) {
                // The catalogue knew it under another name: nothing to add.
                $this->log->record($c, 'ADDED', $official, 'Déjà au catalogue : '.$draft->duplicateOf['name'], $now);

                return null;
            }
            $listing = $draft->listing;
            if ($listing->date < $now->format('Y-m-d')) {
                $this->log->record($c, 'UNREADABLE', $official, 'Le site officiel montre une édition passée.', $now);

                return null;
            }
            $this->log->record($c, 'ADDED', $official, null, $now);

            return $listing;
        } catch (LinkRejected $e) {
            $this->log->record($c, 'UNREADABLE', $official, AddRaceByLinkController::MESSAGES[$e->code()] ?? $e->getMessage(), $now);
        } catch (Throwable $e) {
            $this->log->record($c, 'FAILED', $official, mb_substr($e->getMessage(), 0, 200), $now);
        }

        return null;
    }

    /** Words every race name has: they say nothing about which race it is. */
    private const COMMON_WORDS = ['trail', 'trails', 'course', 'courses', 'run', 'running', 'foulee', 'foulees', 'corrida', 'marathon', 'semi', 'km',
        'de', 'du', 'des', 'la', 'le', 'les', 'l', 'd', 'et', 'en', 'au', 'aux', 'a', 'sur', 'by', 'night', 'nocturne', 'edition', 'eme', 'e', 'saint', 'st', 'ste', 'sainte'];

    /**
     * Same race already in the catalogue: same department, an edition within a
     * day, and a distinctive word in common ("Trail du Glazig" = "Trail - Trail Glazig").
     *
     * @param Candidate $c
     * @param list<Race> $known
     */
    private static function isKnown(array $c, array $known): bool
    {
        $words = self::words($c['name']);
        $day = strtotime($c['date']);
        foreach ($known as $race) {
            if ($race->department() !== $c['department'] || array_intersect($words, self::words($race->name())) === []) {
                continue;
            }
            foreach ($race->editions() as $edition) {
                if (abs(strtotime($edition->date) - $day) <= 86400) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function words(string $name): array
    {
        $words = preg_split('/[^a-z0-9]+/', RaceName::normalize($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($words, static fn (string $w): bool => ! in_array($w, self::COMMON_WORDS, true) && ! ctype_digit($w)));
    }

    private function get(string $path): string
    {
        if ($this->pauseMs > 0) {
            usleep($this->pauseMs * 1000);
        }

        return $this->http->withUserAgent('Cadence-Trailfinder/1.0 (personal race catalogue)')->timeout(30)->get(self::BASE.$path)->throw()->body();
    }
}
