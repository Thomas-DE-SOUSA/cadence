<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Link;

use Cadence\RaceCatalog\Application\Port\LinkedTrack;
use Cadence\RaceCatalog\Application\Port\TrackLinkReader;
use Cadence\RaceCatalog\Domain\Exception\LinkRejected;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Infrastructure\Geo\GpxRoute;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;

/**
 * Reads a course GPX from a link, on the athlete's request only:
 * - Tracedetrail (robots.txt allows; terms allow personal, non-commercial use
 *   crediting "TraceDeTrail"): a course page, or a race page whose courses are
 *   told apart by their profile's length; the GPX is the one its "Télécharger"
 *   button gives a visitor (organisers' courses only, others need an account);
 * - any other site: a direct link to a .gpx file its robots.txt lets us read.
 */
final class HttpTrackLinkReader implements TrackLinkReader
{
    public const TRACEDETRAIL = 'https://tracedetrail.fr';

    /** A course matches the event when their lengths are this close. */
    private const SAME_COURSE = 0.10;

    private const MAX_COURSES = 8;

    public function __construct(private readonly Http $http, private readonly int $pauseMs = 500)
    {
    }

    public function read(string $url, int $eventDistanceMeters): LinkedTrack
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ! str_contains($host, '.')) {
            throw LinkRejected::because(RaceCatalogErrorCode::LINK_INVALID, "\"{$url}\" is not a web address.");
        }
        if ($host === 'tracedetrail.fr' || $host === 'www.tracedetrail.fr') {
            return $this->fromTracedetrail((string) ($parts['path'] ?? '/'), $eventDistanceMeters);
        }

        $this->allowed($url);
        $route = GpxRoute::points($this->get($url)->body());
        if ($route === []) {
            throw LinkRejected::because(RaceCatalogErrorCode::NO_TRACK_ON_PAGE, "{$url} is not a GPX file.");
        }

        return new LinkedTrack($route, (string) preg_replace('/^www\./', '', $host), $url);
    }

    private function fromTracedetrail(string $path, int $eventDistanceMeters): LinkedTrack
    {
        $this->allowed(self::TRACEDETRAIL.$path);
        if (preg_match('#/trace/(\d+)#', $path, $m) === 1) {
            $id = $m[1];
        } else {
            preg_match_all('#/(?:fr|en|es|it|de)/trace/(\d+)#', $this->get(self::TRACEDETRAIL.$path)->body(), $all);
            $ids = array_slice(array_values(array_unique($all[1])), 0, self::MAX_COURSES);
            $id = match (count($ids)) {
                0 => throw LinkRejected::because(RaceCatalogErrorCode::NO_TRACK_ON_PAGE, 'No course on this Tracedetrail page.'),
                1 => $ids[0],
                default => $this->courseOf($ids, $eventDistanceMeters),
            };
        }

        $this->pause();
        $gpx = $this->http->withUserAgent(HttpRacePageReader::USER_AGENT)->timeout(30)->asForm()->post(self::TRACEDETRAIL.'/download/getFile/tracedetrail', [
            'traceID' => $id, 'format' => 'gpx', 'trace' => 1, 'pi' => 0, 'waytypes' => 0, 'devneg' => 0, 'devpos' => 0, 'distance' => 0, 'dir' => 0, 'download' => 1,
        ]);
        $route = $gpx->successful() ? GpxRoute::points($gpx->body()) : [];
        if ($route === []) {
            throw LinkRejected::because(RaceCatalogErrorCode::TRACK_NEEDS_ACCOUNT, "Tracedetrail course {$id} is not downloadable without an account.");
        }

        return new LinkedTrack($route, 'TraceDeTrail', self::TRACEDETRAIL."/fr/trace/{$id}");
    }

    /**
     * The course whose length is the event's, read from each course's public profile (distance;altitude).
     *
     * @param list<string> $ids
     */
    private function courseOf(array $ids, int $eventDistanceMeters): string
    {
        $best = null;
        foreach ($ids as $id) {
            $this->pause();
            $lines = preg_split('/\R/', trim($this->http->withUserAgent(HttpRacePageReader::USER_AGENT)->timeout(20)->get(self::TRACEDETRAIL."/download/getCsv/{$id}/tracedetrail")->body())) ?: [];
            $last = explode(';', (string) end($lines));
            $meters = (int) round((float) str_replace(',', '.', $last[0]) * 1000);
            $gap = abs($meters - $eventDistanceMeters);
            if ($meters > 0 && $gap <= $eventDistanceMeters * self::SAME_COURSE && ($best === null || $gap < $best[1])) {
                $best = [$id, $gap];
            }
        }

        return $best[0] ?? throw LinkRejected::because(RaceCatalogErrorCode::NO_TRACK_ON_PAGE, "No course of about {$eventDistanceMeters} m on this Tracedetrail page.");
    }

    private function allowed(string $url): void
    {
        $parts = parse_url($url);
        $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');
        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
        try {
            $robots = $this->http->withUserAgent(HttpRacePageReader::USER_AGENT)->timeout(10)->get($origin.'/robots.txt');
        } catch (\Throwable) {
            return; // no robots.txt reachable: nothing forbids it
        }
        if ($robots->successful() && ! RobotsTxt::allows($robots->body(), HttpRacePageReader::USER_AGENT, $path)) {
            throw LinkRejected::because(RaceCatalogErrorCode::PAGE_FORBIDDEN, "robots.txt disallows {$path}.");
        }
    }

    private function get(string $url): Response
    {
        try {
            $response = $this->http->withUserAgent(HttpRacePageReader::USER_AGENT)->timeout(30)->get($url);
        } catch (\Throwable $e) {
            throw LinkRejected::because(RaceCatalogErrorCode::PAGE_UNREADABLE, "{$url} cannot be read: {$e->getMessage()}");
        }
        if (! $response->successful()) {
            throw LinkRejected::because(RaceCatalogErrorCode::PAGE_UNREADABLE, "{$url} answered HTTP {$response->status()}.");
        }

        return $response;
    }

    private function pause(): void
    {
        if ($this->pauseMs > 0) {
            usleep($this->pauseMs * 1000);
        }
    }
}
