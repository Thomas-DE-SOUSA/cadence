<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Domain\Service\RaceName;

describe('Domain: race names', function (): void {
    it('reads "St" and "Ste" as "Saint" and "Sainte"', function (): void {
        expect(RaceName::matches('St Valentin Forever Run', 'saint valentin'))->toBeTrue()
            ->and(RaceName::matches('Trail de Ste-Anne', 'sainte anne'))->toBeTrue()
            ->and(RaceName::normalize('Stade de la Forêt'))->toBe('stade de la foret');
    });
});
