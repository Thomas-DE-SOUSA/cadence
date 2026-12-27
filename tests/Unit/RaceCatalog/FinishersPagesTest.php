<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Infrastructure\Source\Finishers\FinishersPages;

$fixture = fn (string $name): string => (string) file_get_contents(__DIR__."/../../Fixtures/race-sources/finishers-{$name}.html");

describe('Source: Finishers, for discovery only', function () use ($fixture): void {
    it('lists the department pages of a region', function () use ($fixture): void {
        expect(FinishersPages::departmentPaths($fixture('region'), '/ou-courir/europe/france/ile-de-france'))
            ->toHaveCount(8)->toContain('/ou-courir/europe/france/ile-de-france/yvelines');
    });

    it('lists the upcoming running races of a department, without walks, rides or triathlons', function () use ($fixture): void {
        $races = FinishersPages::candidates($fixture('department'), '2026-12-28');

        expect(array_column($races, 'name'))->toContain('Saint Valentin Forever Run')->not->toContain('Marche Saint Valentin')->not->toContain('Corrida de Houilles')
            ->and($races[array_search('Saint Valentin Forever Run', array_column($races, 'name'), true)])
            ->toBe(['path' => '/course/saint-valentin-forever-run', 'name' => 'Saint Valentin Forever Run', 'date' => '2027-02-13', 'city' => 'Saint-Germain-en-Laye', 'department' => '78']);
    });

    it('finds the official site behind the redirect', function () use ($fixture): void {
        expect(FinishersPages::officialUrl($fixture('event')))->toBe('https://foreverrun.fr')
            ->and(FinishersPages::officialUrl('<html></html>'))->toBeNull();
    });
});
