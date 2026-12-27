<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Service;

use DateTimeImmutable;

/**
 * Is a source still feeding the catalogue? Read from its last passes, newest first:
 * failing (last passes failed, nothing read, no good pass for 36 h) or to watch
 * (far fewer listings than usual, many rejected). Pure.
 *
 * @phpstan-type Run array{status: string, started_at: string, read: int, rejected: int, error: ?string}
 * @phpstan-type Health array{level: 'OK'|'WARNING'|'FAILING', problems: list<string>}
 */
final class SourceHealth
{
    /** Nightly passes: past this, the scheduler or the source stopped. */
    public const MAX_HOURS_WITHOUT_SUCCESS = 36;

    /** A pass reading less than this share of the usual count is suspicious. */
    private const DROP_SHARE = 0.5;

    private const MAX_REJECTED_SHARE = 0.2;

    /**
     * @param list<Run> $runs        this source's passes, newest first
     * @param bool      $countsMatter false for a discovery source: reading nothing new is normal
     *
     * @return Health
     */
    public static function of(array $runs, DateTimeImmutable $now, bool $countsMatter = true): array
    {
        $finished = array_values(array_filter($runs, static fn (array $r): bool => $r['status'] !== 'RUNNING'));
        if ($finished === []) {
            return ['level' => 'WARNING', 'problems' => ['Jamais synchronisée.']];
        }

        $failing = [];
        $warnings = [];
        $failedInARow = 0;
        while ($failedInARow < count($finished) && $finished[$failedInARow]['status'] === 'FAILED') {
            ++$failedInARow;
        }
        if ($failedInARow > 0) {
            $error = trim((string) $finished[0]['error']);
            $failing[] = ($failedInARow === 1 ? 'La dernière passe a échoué' : "Les {$failedInARow} dernières passes ont échoué")
                .($error !== '' ? ' : '.mb_strimwidth($error, 0, 140, '…') : '.');
        }

        $succeeded = array_values(array_filter($finished, static fn (array $r): bool => $r['status'] === 'SUCCEEDED'));
        $last = $succeeded[0] ?? null;
        if ($last === null) {
            return ['level' => 'FAILING', 'problems' => [...$failing, 'Aucune passe réussie.']];
        }
        $hours = intdiv($now->getTimestamp() - (new DateTimeImmutable($last['started_at']))->getTimestamp(), 3600);
        if ($hours > self::MAX_HOURS_WITHOUT_SUCCESS) {
            $failing[] = "Pas de passe réussie depuis {$hours} h.";
        }

        $usual = ! $countsMatter ? null : self::median(array_map(static fn (array $r): int => $r['read'], array_slice($succeeded, 1, 5)));
        if ($usual !== null && $usual > 0 && $last['read'] === 0) {
            $failing[] = "La dernière passe n'a lu aucune course (d'habitude ~{$usual}).";
        } elseif ($usual !== null && $usual >= 10 && $last['read'] < $usual * self::DROP_SHARE) {
            $warnings[] = "{$last['read']} courses lues contre ~{$usual} d'habitude : la source a peut-être changé.";
        }
        if ($last['read'] >= 10 && $last['rejected'] > $last['read'] * self::MAX_REJECTED_SHARE) {
            $warnings[] = "{$last['rejected']} annonces rejetées sur {$last['read']}.";
        }

        return [
            'level' => $failing !== [] ? 'FAILING' : ($warnings !== [] ? 'WARNING' : 'OK'),
            'problems' => [...$failing, ...$warnings],
        ];
    }

    /** @param list<int> $values */
    private static function median(array $values): ?int
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $n = count($values);

        return intdiv($values[intdiv($n - 1, 2)] + $values[intdiv($n, 2)], 2);
    }
}
