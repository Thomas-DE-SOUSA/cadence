<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Infrastructure\Source\Adeorun\AdeorunCalendarParser;
use Cadence\RaceCatalog\Infrastructure\Source\Adeorun\AdeorunSource;
use Illuminate\Http\Client\Factory;
use Tests\Support\Fakes\FixedClock;

describe('Source: Adeorun calendar', function (): void {
    it('reads the upcoming running events of a region page, without kids races, walks or rides', function (): void {
        $events = AdeorunCalendarParser::parse((string) file_get_contents(__DIR__.'/../../Fixtures/race-sources/adeorun-region.html'));
        $yerres = $events[0];

        expect(count($events))->toBeGreaterThanOrEqual(10)
            ->and(array_column($events, 'name'))->not->toContain('Run and Bike de Noiseau')
            ->and($yerres)->toMatchArray(['subdomain' => 'yerres-trail-by-night', 'name' => 'Yerres Trail By Night', 'date' => '2027-01-15', 'city' => 'Yerres', 'department' => '91'])
            ->and(array_column($yerres['formats'], 'distanceMeters'))->toBe([12000, 22000])
            ->and($yerres['formats'][0])->toMatchArray(['trail' => true, 'startTime' => '17:15', 'priceCents' => 1869, 'full' => true]);
    });

    it('turns them into listings of the zone, with their registration state', function (): void {
        $http = new Factory();
        $http->fake([AdeorunSource::CALENDAR.'/region/ile-de-france' => $http->response((string) file_get_contents(__DIR__.'/../../Fixtures/race-sources/adeorun-region.html'))]);
        $listings = iterator_to_array((new AdeorunSource($http, FixedClock::at('2026-12-27T10:00:00+00:00'), 0))->listings(['idf']), false);
        $yerres = $listings[0];

        expect($yerres->source)->toBe('ADEORUN')
            ->and($yerres->registrationUrl)->toBe('https://yerres-trail-by-night.adeorun.com/')
            ->and($yerres->registrationStatus)->toBe('FULL')
            ->and($yerres->events[0]->kind)->toBe('TRAIL')
            ->and(count($listings))->toBeGreaterThanOrEqual(10);
        $http->assertSentCount(1);
    });
});
