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
