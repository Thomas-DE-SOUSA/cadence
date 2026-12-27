<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Infrastructure\Source\Klikego\KlikegoEventParser;
use Cadence\RaceCatalog\Infrastructure\Source\RaceText;

describe('Reading the D+ of each event in a race description', function (): void {
    it('gives each D+ to the last event mentioned before it (real Klikego page)', function (): void {
        $text = KlikegoEventParser::description((string) file_get_contents(__DIR__.'/../../Fixtures/race-sources/klikego-event.html'));

        expect(RaceText::elevationGains($text, [6000, 16000, 31000]))->toBe([31000 => 800, 16000 => 400]);
    });

    it('reads the D+ written in event names', function (string $text, array $distances, array $expected): void {
        expect(RaceText::elevationGains($text, $distances))->toBe($expected);
    })->with([
        'Protiming offers' => ['Course La Sanglier - 25km (550D+) Course La Chevreuil - 15km (440D+)', [15000, 25000], [25000 => 550, 15000 => 440]],
        'D+ before the number' => ['Le 28 km : D+ 1 250 m, ravitaillements au 10e et 20e', [28000], [28000 => 1250]],
        'dénivelé positif' => ['Trail de 12 km avec un dénivelé positif de 320 m', [12000], [12000 => 320]],
        'one event, D+ before it' => ['750 m de D+ pour ce trail de 21 km', [21000], [21000 => 750]],
        'list with environ' => ['- 6km. Départ à 18h30. 100m D+ environ - 12km (2 boucles de 6km). Départ à 18h. 200m D+ environ', [6000, 12000], [6000 => 100, 12000 => 200]],
    ]);

    it('ignores implausible values and unknown distances', function (): void {
        expect(RaceText::elevationGains('10 km avec 4000 m D+ et un 15e km plat', [10000]))->toBe([])
            ->and(RaceText::elevationGains('Rando de 15 km, 300 m D+', [10000]))->toBe([])
            ->and(RaceText::elevationGains('Aucun dénivelé à signaler sur ce 10 km', [10000]))->toBe([]);
    });
});

describe('A D+ given per lap', function (): void {
    it('multiplies it by the laps of each event', function (string $text, array $distances, array $expected): void {
        expect(RaceText::elevationGains($text, $distances))->toBe($expected);
    })->with([
        'laps said after each distance (real Klikego page)' => [
            "Deux courses de 5 et 10 km pour cette troisième édition. NB : les amoureux de dénivelés seront comblés avec 127 mètres de D+ sur chaque tour (254 m sur 10 Km). Départ 18h00 : 5 km - un tour de cricuit\nDépart 19h15 : 10 km - deux tours de circuits",
            [5000, 10000],
            [5000 => 127, 10000 => 254],
        ],
        'lap length' => ['Le trail se court sur une boucle de 7 km (180 m D+ par boucle) : 7 km, 14 km ou 21 km.', [7000, 14000, 21000], [7000 => 180, 14000 => 360, 21000 => 540]],
        'figures in digits' => ['Le 15 km (3 boucles) affiche 90 m de dénivelé positif /tour.', [15000], [15000 => 270]],
        'an event whose own D+ is also given keeps it' => ['10 km : 2 tours, 20 km : 4 tours. 60 m D+ par tour. Le 20 km : 250 m D+ au total.', [10000, 20000], [10000 => 120, 20000 => 250]],
    ]);

    it('gives nothing when the laps are unknown', function (): void {
        expect(RaceText::elevationGains('Course de 10 km, 60 m D+ par tour.', [10000]))->toBe([]);
    });
});

describe('Common ways organisers write it (real Klikego pages)', function (): void {
    it('reads them', function (string $text, array $distances, array $expected): void {
        expect(RaceText::elevationGains($text, $distances))->toBe($expected);
    })->with([
        'D+ before the figure, no unit' => ['- **Trail 24 km** ⏰ Départ à 9h00 D+ 480 🍊 2 Ravitaillements - **Trail 15 km** D+ 300 ⏰ Départ à 9h15 - **Trail 6 km** D+ 100 ⏰ Départ à 9h30', [6000, 15000, 24000], [24000 => 480, 15000 => 300, 6000 => 100]],
        '"kms"' => ['Xtrem Snow Trail by UTMA 26 kms 650D+ départ à 16H30. Snow Trail 10 kms 320D+ départ à 17H00. Little Snow Trail 5 kms 150D+ départ à 16H45', [5000, 10000, 26000], [26000 => 650, 10000 => 320, 5000 => 150]],
        'slashes' => ['Trail 24kms / 850 D+ / départ 8h30 / 2 ravitos / 16 euros Trail 8 kms / 290 D+ / départ 10h15', [8000, 24000], [24000 => 850, 8000 => 290]],
    ]);

    it('does not take a distance, a time or a price after "D+" for one', function (): void {
        expect(RaceText::elevationGains('Trail 20 km, D+ 15 km de montée', [20000]))->toBe([])
            ->and(RaceText::elevationGains('Trail 20 km D+ 2027', [20000]))->toBe([])
            ->and(RaceText::elevationGains('Trail 20 km, D+ 12 € de supplément', [20000]))->toBe([]);
    });
});
