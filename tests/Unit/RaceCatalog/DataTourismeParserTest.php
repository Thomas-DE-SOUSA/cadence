<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Infrastructure\Source\DataTourisme\DataTourismeListingParser;

/** A row of the regional DATAtourisme CSV (columns as published on data.gouv.fr). */
function dtRow(array $o = []): array
{
    return array_merge([
        'Nom_du_POI' => 'Semi Marathon du Finistère 2027',
        'Categories_de_POI' => 'https://www.datatourisme.fr/ontology/core#EntertainmentAndEvent|https://www.datatourisme.fr/ontology/core#SportsEvent|http://schema.org/Event',
        'Latitude' => '48.27526',
        'Longitude' => '-4.58922',
        'Adresse_postale' => 'Quai Louis Auguste Tephany',
        'Code_postal_et_commune' => '29570#Camaret-sur-Mer',
        'Periodes_regroupees' => '2027-02-21<->2027-02-21',
        'Contacts_du_POI' => '#https://www.klikego.com/inscription/semi-marathon-du-finistere-2027/running/1779989495415-1<>https://semi-finistere.example/',
        'Description' => '',
        'URI_ID_du_POI' => 'https://data.datatourisme.fr/38/1770c7df-4b66-35f7-b96c-0e2484dd87e5',
    ], $o);
}

describe('DATAtourisme row → race listing', function (): void {
    it('reads a road race with its place, date, department and links', function (): void {
        $l = DataTourismeListingParser::parse(dtRow());

        expect($l)->not->toBeNull()
            ->and($l->source)->toBe('DATATOURISME')
            ->and($l->externalId)->toBe('https://data.datatourisme.fr/38/1770c7df-4b66-35f7-b96c-0e2484dd87e5')
            ->and($l->city)->toBe('Camaret-sur-Mer')
            ->and($l->department)->toBe('29')
            ->and($l->latitude)->toBe(48.27526)
            ->and($l->date)->toBe('2027-02-21')
            ->and($l->registrationUrl)->toStartWith('https://www.klikego.com/inscription/')
            ->and($l->officialUrl)->toBe('https://semi-finistere.example/')
            ->and($l->registrationStatus)->toBe('UNKNOWN')
            ->and(array_map(fn ($e) => [$e->distanceMeters, $e->kind], $l->events))->toBe([[21097, 'ROAD']]);
    });

    it('reads trail distances from the text, leaving out walking ones', function (): void {
        $l = DataTourismeListingParser::parse(dtRow([
            'Nom_du_POI' => 'Trail du Kreiz Breizh - TKB',
            'Description' => 'Trois parcours : 12 km, 25,5 km et 52 km. Marche nordique 10 km.',
            'Code_postal_et_commune' => '56930#Pluméliau-Bieuzy',
        ]));

        expect(array_map(fn ($e) => [$e->distanceMeters, $e->kind], $l->events))->toBe([[12000, 'TRAIL'], [25500, 'TRAIL'], [52000, 'TRAIL']])
            ->and($l->department)->toBe('56');
    });

    it('keeps a race whose distances are not given', function (): void {
        expect(DataTourismeListingParser::parse(dtRow(['Nom_du_POI' => 'Trail de Spézet']))?->events)->toBe([]);
    });

    it('ignores what is not an event', function (): void {
        expect(DataTourismeListingParser::parse(dtRow(['Categories_de_POI' => 'https://www.datatourisme.fr/ontology/core#SportsAndLeisurePlace'])))->toBeNull();
    });

    it('ignores events that are not running races', function (string $name): void {
        expect(DataTourismeListingParser::parse(dtRow(['Nom_du_POI' => $name])))->toBeNull();
    })->with([
        'Concert de Noël', 'Randonnée VTT des Ajoncs', 'Sortie Running Nature pendant les vacances', 'Initiation trail',
        'Le CROSS Etel ouvre ses portes', "Ultra simples, les plantes aromatiques au service des sports d'endurance", 'Sport - Cross Triathlon de Jablines-Annet',
    ]);

    it('reads an ultra-tour as a trail', function (): void {
        expect(DataTourismeListingParser::parse(dtRow(['Nom_du_POI' => "UTCA - Ultra Tour des Côtes d'Armor", 'Description' => 'Le grand parcours fait 105 km.']))?->events[0]->kind)->toBe('TRAIL');
    });

    it('ignores a running activity spread over several days (not a race day)', function (): void {
        expect(DataTourismeListingParser::parse(dtRow(['Nom_du_POI' => 'Trail découverte', 'Periodes_regroupees' => '2026-12-19<->2027-01-03'])))->toBeNull();
    });

    it('takes the first day of a race weekend', function (): void {
        expect(DataTourismeListingParser::parse(dtRow(['Nom_du_POI' => 'Trail Landes et Bruyères', 'Periodes_regroupees' => '2027-04-23<->2027-04-25']))?->date)->toBe('2027-04-23');
    });

    it('maps Corsica and overseas postcodes to their department', function (): void {
        expect(DataTourismeListingParser::parse(dtRow(['Code_postal_et_commune' => '20000#Ajaccio']))?->department)->toBe('2A')
            ->and(DataTourismeListingParser::parse(dtRow(['Code_postal_et_commune' => '97400#Saint-Denis']))?->department)->toBe('974');
    });

    it('ignores a row without coordinates', function (): void {
        expect(DataTourismeListingParser::parse(dtRow(['Latitude' => ''])))->toBeNull();
    });
});
