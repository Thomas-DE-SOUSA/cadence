<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Application\Port\RaceSource;
use Cadence\RaceCatalog\Application\Port\SyncRequests;
use Cadence\RaceCatalog\Domain\Model\SyncRun;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\Port\RaceTrackRepository;
use Cadence\RaceCatalog\Domain\Port\SyncRunRepository;
use Cadence\RaceCatalog\Infrastructure\Read\RaceView;
use Cadence\RaceCatalog\Infrastructure\Read\SyncHealthView;
use Cadence\RaceCatalog\Infrastructure\Source\Finishers\DiscoveryLog;
use Cadence\RaceCatalog\Infrastructure\Source\SyncZones;
use Cadence\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * GET /races/sources — "Sources & synchro": where races come from, the last
 * passes, and (for the catalogue's admins) the "sync now" button.
 *
 * @phpstan-import-type SyncRunSnapshot from SyncRun
 */
final class ShowSourcesController
{
    private const DESCRIPTIONS = [
        'DATATOURISME' => 'Open data des offices de tourisme (data.gouv.fr)',
        'KLIKEGO' => 'Plateforme d\'inscription — forte en Bretagne',
        'PROTIMING' => 'Inscription et chronométrage — forte en Île-de-France',
        'ADEORUN' => 'Plateforme d\'inscription — Île-de-France et Nord',
        'FINISHERS' => 'Repère les courses manquantes ; leurs infos sont lues sur leur site officiel',
    ];

    private const ZONE_NAMES = ['bre' => 'Bretagne', 'idf' => 'Île-de-France', 'pdl' => 'Pays de la Loire', 'nor' => 'Normandie'];

    /** A pass still "running" after this long died without finishing. */
    private const STALE_RUN_SECONDS = 30 * 60;

    public function __construct(
        private readonly SyncRunRepository $runs,
        private readonly RaceRepository $races,
        private readonly RaceTrackRepository $tracks,
        private readonly SyncRequests $requests,
        private readonly Clock $clock,
        private readonly Application $app,
        private readonly SyncHealthView $health,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $now = $this->clock->now();
        $runs = array_map(static fn (SyncRun $r): array => $r->toSnapshot(), $this->runs->latest(40));
        $running = array_filter($runs, fn (array $r): bool => $this->state($r, $now) === 'RUNNING');
        $refs = DB::table('race_source_refs')->select('source', DB::raw('count(*) as total'))->groupBy('source')->pluck('total', 'source');
        /** @var list<string> $zones */
        $zones = config('cadence.trailfinder.zones');
        $health = array_column($this->health->bySource(), null, 'key');

        return Inertia::render('Races/Sources', [
            'now' => $now->format(DATE_ATOM),
            'sources' => array_map(function (RaceSource $source) use ($runs, $refs, $now, $health): array {
                $last = array_values(array_filter($runs, static fn (array $r): bool => $r['source'] === $source->key()))[0] ?? null;

                return [
                    'key' => $source->key(),
                    'name' => RaceView::sourceName($source->key()),
                    'description' => self::DESCRIPTIONS[$source->key()] ?? '',
                    'enabled' => true,
                    'state' => $last === null ? 'NEVER' : $this->state($last, $now),
                    'lastRunAt' => $last['started_at'] ?? null,
                    'lastRunSeconds' => $last === null ? null : self::seconds($last),
                    'added' => $last === null ? 0 : $last['discovered'] + $last['editions_added'],
                    'updated' => $last['revised'] ?? 0,
                    'errors' => $last['rejected'] ?? 0,
                    'racesTotal' => (int) ($refs[$source->key()] ?? 0),
                    'health' => $health[$source->key()]['level'] ?? 'OK',
                    'problems' => $health[$source->key()]['problems'] ?? [],
                ];
            }, iterator_to_array($this->app->tagged('race-catalog.sources'), false)),
            'runs' => array_map(fn (array $r): array => [
                'id' => $r['id'],
                'source' => RaceView::sourceName($r['source']),
                'startedAt' => $r['started_at'],
                'trigger' => $r['trigger'],
                'durationSeconds' => self::seconds($r),
                'added' => $r['discovered'] + $r['editions_added'],
                'updated' => $r['revised'],
                'merged' => 0,
                'errors' => $r['rejected'],
                'state' => $this->state($r, $now),
            ], $runs),
            'zones' => array_map(static fn (string $z): string => self::ZONE_NAMES[$z] ?? strtoupper($z), array_filter($zones, static fn (string $z): bool => SyncZones::departments($z) !== [])),
            'stats' => [...$this->races->stats($now->format('Y-m-d')), 'withTrack' => $this->tracks->racesWithTrack()],
            'nextRunLabel' => 'Cette nuit, '.str_replace(':', ' h ', (string) config('cadence.trailfinder.sync_at')),
            'syncing' => $this->requests->isPending() || $running !== [],
            'canSync' => self::isAdmin($request),
            // Races spotted but whose official site could not be read: to add by hand.
            'toAddByHand' => self::isAdmin($request) ? DiscoveryLog::toAddByHand($now->format('Y-m-d')) : [],
        ]);
    }

    public static function isAdmin(Request $request): bool
    {
        /** @var list<string> $admins */
        $admins = config('cadence.trailfinder.admins');
        $email = $request->user()?->getAttribute('email');

        return is_string($email) && in_array(mb_strtolower($email), $admins, true);
    }

    /** @param SyncRunSnapshot $r */
    private function state(array $r, DateTimeImmutable $now): string
    {
        return match ($r['status']) {
            'RUNNING' => $now->getTimestamp() - (new DateTimeImmutable($r['started_at']))->getTimestamp() > self::STALE_RUN_SECONDS ? 'ERROR' : 'RUNNING',
            'FAILED' => 'ERROR',
            default => $r['rejected'] > 0 ? 'WARNING' : 'OK',
        };
    }

    /** @param SyncRunSnapshot $r */
    private static function seconds(array $r): int
    {
        return $r['finished_at'] === null ? 0 : (new DateTimeImmutable($r['finished_at']))->getTimestamp() - (new DateTimeImmutable($r['started_at']))->getTimestamp();
    }
}
