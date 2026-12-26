<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\Port\ExtractedRace;
use Cadence\RaceCatalog\Application\UseCase\AddRaceByLink\AnalyseRacePageUseCase;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Domain\Enum\ListingOutcome;
use Cadence\RaceCatalog\Domain\Exception\LinkRejected;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Infrastructure\Link\RobotsTxt;
use Tests\Support\Fakes\FixedClock;
use Tests\Support\Fakes\FixedIdGenerator;
use Tests\Support\Fakes\InMemoryRaceRepository;
use Tests\Support\Fakes\RecordingAuditTrail;
use Tests\Support\Fakes\RecordingEventPublisher;
use Tests\Support\Fakes\StubGeocoder;
use Tests\Support\Fakes\StubRaceExtractor;
use Tests\Support\Fakes\StubRacePageReader;

const CHAOS_URL = 'https://trail-des-chaos.example/';

function chaos(string $date = '2027-05-30', string $city = 'Huelgoat', array $events = [['15 km', 15000, 420], ['32 km', 32000, 980], ['Rando', 0, null]]): ExtractedRace
{
    return new ExtractedRace('Trail des Chaos', $date, $city, '29', null, 'https://www.klikego.com/inscription/chaos', array_map(
        static fn (array $e): array => ['name' => $e[0], 'distanceMeters' => $e[1], 'elevationGainMeters' => $e[2], 'kind' => 'TRAIL', 'priceCents' => 1500],
        $events,
    ), 'HIGH');
}

beforeEach(function (): void {
    $this->races = new InMemoryRaceRepository();
    $this->clock = FixedClock::at('2026-12-27T10:00:00+00:00');
    $this->analyse = fn (?ExtractedRace $race, ?StubRacePageReader $pages = null) => (new AnalyseRacePageUseCase(
        $pages ?? new StubRacePageReader(), $this->extractor = new StubRaceExtractor($race), new StubGeocoder(['Huelgoat' => [48.3622, -3.7464]]), $this->races, $this->clock,
    ));
    $this->record = fn (RecordListingInput $l) => (new RecordListingUseCase($this->races, new FixedIdGenerator(['01900000-0000-7000-8000-0000000000d1', '01900000-0000-7000-8000-0000000000d2']), $this->clock, new RecordingEventPublisher(), new RecordingAuditTrail()))->execute($l);
});

describe('Feature: Adding a race by its link', function (): void {
    it('reads the page into a draft placed on the map, with the running events only', function (): void {
        $draft = ($this->analyse)(chaos())->execute(CHAOS_URL);

        expect($draft->listing->source)->toBe('LINK')
            ->and($draft->listing->externalId)->toBe(CHAOS_URL)
            ->and($draft->listing->officialUrl)->toBe(CHAOS_URL)
            ->and($draft->listing->registrationUrl)->toBe('https://www.klikego.com/inscription/chaos')
            ->and($draft->listing->latitude)->toBe(48.3622)
            ->and(array_map(static fn (RaceEventInput $e) => $e->distanceMeters, $draft->listing->events))->toBe([15000, 32000])
            ->and($draft->duplicateOf)->toBeNull()
            ->and($this->extractor->today)->toBe('2026-12-27');
        expect(($this->record)($draft->listing)->outcome)->toBe(ListingOutcome::DISCOVERED);
    });

    it('spots the race already in the catalogue, and adding merges into it', function (): void {
        $known = ($this->record)(new RecordListingInput('KLIKEGO', 'k-chaos', 'Trail des Chaos de Huelgoat', 'Huelgoat', '29', 48.3622, -3.7464, '2027-05-30', null, null, 'OPEN', [new RaceEventInput('', 15000, null, 'TRAIL', null, null)]));

        $draft = ($this->analyse)(chaos())->execute(CHAOS_URL);
        expect($draft->duplicateOf)->toBe(['raceId' => $known->raceId, 'name' => 'Trail des Chaos de Huelgoat', 'date' => '2027-05-30']);

        $added = ($this->record)($draft->listing);
        expect($added->raceId)->toBe($known->raceId)
            ->and($added->outcome)->toBe(ListingOutcome::REVISED);
    });

    it('turns the page away when no race can be added from it', function (?ExtractedRace $race, string $url, RaceCatalogErrorCode $code): void {
        expect(fn () => ($this->analyse)($race)->execute($url))->toThrow(fn (LinkRejected $e) => expect($e->code())->toBe($code->value));
    })->with([
        'not a link' => [fn () => chaos(), 'trail des chaos', RaceCatalogErrorCode::LINK_INVALID],
        'no race on the page' => [null, CHAOS_URL, RaceCatalogErrorCode::NO_RACE_ON_PAGE],
        'no real date' => [fn () => chaos('2027-02-30'), CHAOS_URL, RaceCatalogErrorCode::NO_RACE_ON_PAGE],
        'a town nobody knows' => [fn () => chaos(city: 'Nullepart'), CHAOS_URL, RaceCatalogErrorCode::CITY_UNKNOWN],
    ]);

    it('passes on why the page could not be read', function (): void {
        $pages = new StubRacePageReader(error: LinkRejected::because(RaceCatalogErrorCode::PAGE_FORBIDDEN, 'robots'));

        expect(fn () => ($this->analyse)(chaos(), $pages)->execute(CHAOS_URL))->toThrow(LinkRejected::class);
    });
});

describe('robots.txt', function (): void {
    it('follows the group for our agent, else "*", the longest rule winning', function (string $robots, string $path, bool $allowed): void {
        expect(RobotsTxt::allows($robots, 'Cadence-Trailfinder/1.0 (personal race catalogue)', $path))->toBe($allowed);
    })->with([
        'nothing said' => ['', '/course', true],
        'all disallowed' => ["User-agent: *\nDisallow: /", '/course', false],
        'a folder' => ["User-agent: *\nDisallow: /documents/", '/documents/x.gpx', false],
        'outside the folder' => ["User-agent: *\nDisallow: /documents/", '/inscription/x', true],
        'allow is longer' => ["User-agent: *\nDisallow: /\nAllow: /inscription/", '/inscription/x', true],
        'wildcard' => ["User-agent: *\nDisallow: /*.pdf$", '/reglement.pdf', false],
        'other bots only' => ["User-agent: GPTBot\nDisallow: /\n\nUser-agent: *\nAllow: /", '/course', true],
        'empty disallow' => ["User-agent: *\nDisallow:", '/course', true],
    ]);
});
