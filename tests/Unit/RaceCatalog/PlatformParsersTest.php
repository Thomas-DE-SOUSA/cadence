<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Infrastructure\Source\Klikego\KlikegoSearchParser;
use Cadence\RaceCatalog\Infrastructure\Source\Protiming\ProtimingEventParser;
use Cadence\RaceCatalog\Infrastructure\Source\Protiming\ProtimingListParser;
use Cadence\RaceCatalog\Infrastructure\Source\RaceText;

/* Real pages, trimmed to a few races (fetched 2026-12-26). */
function raceSourcePage(string $name): string
{
    return (string) file_get_contents(__DIR__.'/../../Fixtures/race-sources/'.$name);
}

describe('Klikego search page', function (): void {
    it('reads each race card: stable id, link, date, name, town, department, distances', function (): void {
        $races = KlikegoSearchParser::parse(raceSourcePage('klikego-search.html'));
        $quimper = collect($races)->firstWhere('id', '1477035945696');

        expect($races)->toHaveCount(15)
            ->and($quimper)->toMatchArray([
                'url' => 'https://www.klikego.com/inscription/la-corrida-de-quimper-29eme-edition-2026/course-a-pied-running/1477035945696-18',
                'date' => '2026-12-27',
                'name' => 'La Corrida de Quimper - 29ème édition',
                'city' => 'Quimper',
                'department' => '29',
                'distances' => [6000, 9200],
            ]);
    });

    it('takes the first day of a two-day event and drops kids\' distances', function (): void {
        $races = collect(KlikegoSearchParser::parse(raceSourcePage('klikego-search.html')));

        expect($races->firstWhere('name', 'La Nordique de Lorient 2027')['date'])->toBe('2027-03-20')
            ->and($races->firstWhere('name', '3eme RURban Noz Trail de Daoulas')['distances'])->toBe([5000, 10000]);
    });
});

describe('Protiming list and event pages', function (): void {
    it('reads each listed event with its place, type, status and day span', function (): void {
        $rows = collect(ProtimingListParser::parse(raceSourcePage('protiming-list.html')));

        expect($rows)->toHaveCount(6)
            ->and($rows->firstWhere('id', '8688'))->toMatchArray([
                'path' => '/events/8688-la-course-des-resolutions', 'date' => '2027-01-10', 'name' => 'La Course des Résolutions',
                'city' => 'Massy', 'department' => '91', 'type' => 'Running', 'status' => 'Inscriptions ouvertes',
            ])
            ->and($rows->firstWhere('id', '8487')['status'])->toBe('Inscriptions clôturées')
            ->and($rows->firstWhere('id', '8690'))->toMatchArray(['date' => '2026-11-15', 'endDate' => '2026-12-28']);
    });

    it('reads the running events of an event page, without the walk', function (): void {
        expect(ProtimingEventParser::events(raceSourcePage('protiming-event.html')))->toBe([
            ['name' => '10km COURSE', 'distanceMeters' => 10000, 'priceCents' => 2000, 'available' => true],
        ]);
    });
});

describe('Race text rules', function (): void {
    it('tells running races from walks, rides and the rest', function (string $name, bool $platformSaysRunning, bool $expected): void {
        expect(RaceText::isRunningRace($name, $platformSaysRunning))->toBe($expected);
    })->with([
        ['GACOLOR', true, true],
        ['Marche Nordique du Léon Trégor Athlétisme', true, false],
        ['NORDIQUE DE SAINT AVÉ', true, false],
        ['Trail et marche nordique de Villenave', true, true],
        ['Randonnée caritative à Remungol', true, false],
        ['Courses hippiques de Vincennes', false, false],
        ['Les Foulées de Plaintel', false, true],
        ['Fest-noz de la Saint-Patrick', false, false],
    ]);

    it('reads French list dates', function (): void {
        expect(RaceText::frenchDate('2 janv. 2027'))->toBe('2027-01-02')
            ->and(RaceText::frenchDate('20–21 mars 2027'))->toBe('2027-03-20')
            ->and(RaceText::frenchDate('14 févr. 2027'))->toBe('2027-02-14')
            ->and(RaceText::frenchDate('Dernière minute'))->toBeNull();
    });
});
