<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Domain\Service\SourceHealth;

function pass(string $status, int $read, string $at, int $rejected = 0, ?string $error = null): array
{
    return ['status' => $status, 'started_at' => "{$at}T03:00:00+00:00", 'read' => $read, 'rejected' => $rejected, 'error' => $error];
}

$now = new DateTimeImmutable('2026-12-28T09:00:00+00:00');

describe('Rule: a source is watched from its last passes', function () use ($now): void {
    it('is fine when the last nights read as usual', function () use ($now): void {
        expect(SourceHealth::of([pass('SUCCEEDED', 120, '2026-12-28'), pass('SUCCEEDED', 118, '2026-12-27'), pass('SUCCEEDED', 125, '2026-12-26')], $now))
            ->toBe(['level' => 'OK', 'problems' => []]);
    });

    it('fails when the last passes failed, saying the error and for how long', function () use ($now): void {
        $h = SourceHealth::of([pass('FAILED', 0, '2026-12-28', error: 'HTTP 503'), pass('FAILED', 0, '2026-12-27', error: 'HTTP 503'), pass('SUCCEEDED', 120, '2026-12-26')], $now);

        expect($h['level'])->toBe('FAILING')
            ->and($h['problems'])->toBe(['Les 2 dernières passes ont échoué : HTTP 503', 'Pas de passe réussie depuis 54 h.']);
    });

    it('fails when a pass suddenly reads nothing', function () use ($now): void {
        $h = SourceHealth::of([pass('SUCCEEDED', 0, '2026-12-28'), pass('SUCCEEDED', 57, '2026-12-27'), pass('SUCCEEDED', 55, '2026-12-26')], $now);

        expect($h)->toBe(['level' => 'FAILING', 'problems' => ["La dernière passe n'a lu aucune course (d'habitude ~56)."]]);
    });

    it('does not mind a discovery source finding nothing new', function () use ($now): void {
        expect(SourceHealth::of([pass('SUCCEEDED', 0, '2026-12-28'), pass('SUCCEEDED', 30, '2026-12-27')], $now, countsMatter: false))->toBe(['level' => 'OK', 'problems' => []]);
    });

    it('warns when far fewer listings than usual, or many rejected', function () use ($now): void {
        expect(SourceHealth::of([pass('SUCCEEDED', 40, '2026-12-28'), pass('SUCCEEDED', 120, '2026-12-27'), pass('SUCCEEDED', 124, '2026-12-26')], $now)['problems'])
            ->toBe(['40 courses lues contre ~122 d\'habitude : la source a peut-être changé.'])
            ->and(SourceHealth::of([pass('SUCCEEDED', 100, '2026-12-28', rejected: 30)], $now))->toBe(['level' => 'WARNING', 'problems' => ['30 annonces rejetées sur 100.']]);
    });

    it('fails when the nightly passes stopped, and warns a source never synced', function () use ($now): void {
        expect(SourceHealth::of([pass('SUCCEEDED', 120, '2026-12-25')], $now)['problems'])->toBe(['Pas de passe réussie depuis 78 h.'])
            ->and(SourceHealth::of([], $now))->toBe(['level' => 'WARNING', 'problems' => ['Jamais synchronisée.']])
            ->and(SourceHealth::of([pass('RUNNING', 0, '2026-12-28'), pass('SUCCEEDED', 120, '2026-12-27')], $now)['level'])->toBe('OK');
    });
});
