<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Link;

use Cadence\RaceCatalog\Application\Port\RacePageReader;
use Cadence\RaceCatalog\Domain\Exception\LinkRejected;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Illuminate\Http\Client\Factory as Http;

/**
 * Fetches a race page once, as Cadence-Trailfinder, only if the site's
 * robots.txt lets us; keeps its readable text and its JSON-LD (Event data).
 */
final class HttpRacePageReader implements RacePageReader
{
    public const USER_AGENT = 'Cadence-Trailfinder/1.0 (personal race catalogue)';

    private const MAX_CHARS = 40_000;

    /** Less readable text than this: the page is drawn by JavaScript, nothing to read. */
    private const MIN_CHARS = 200;

    /** Hosts read through their sync source, or whose terms forbid it. */
    private const REFUSED_HOSTS = ['athle.fr', 'bases.athle.fr', 'finishers.com', 'kikourou.net', 'mile-republic.com'];

    public function __construct(private readonly Http $http)
    {
    }

    public function read(string $url): string
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        foreach (self::REFUSED_HOSTS as $refused) {
            if ($host === $refused || str_ends_with($host, '.'.$refused)) {
                throw LinkRejected::because(RaceCatalogErrorCode::PAGE_FORBIDDEN, "{$host} does not allow reading its pages.");
            }
        }
        $origin = ($parts['scheme'] ?? 'https').'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        try {
            $robots = $this->http->withUserAgent(self::USER_AGENT)->timeout(10)->get($origin.'/robots.txt');
            if ($robots->successful() && ! RobotsTxt::allows($robots->body(), self::USER_AGENT, $path)) {
                throw LinkRejected::because(RaceCatalogErrorCode::PAGE_FORBIDDEN, "{$host}'s robots.txt disallows {$path}.");
            }
            $page = $this->http->withUserAgent(self::USER_AGENT)->timeout(20)->get($url);
        } catch (LinkRejected $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw LinkRejected::because(RaceCatalogErrorCode::PAGE_UNREADABLE, "{$url} cannot be read: {$e->getMessage()}");
        }
        if (in_array($page->status(), [401, 403, 429], true)) {
            throw LinkRejected::because(RaceCatalogErrorCode::PAGE_FORBIDDEN, "{$url} blocks automated reading (HTTP {$page->status()}).");
        }
        if (! $page->successful()) {
            throw LinkRejected::because(RaceCatalogErrorCode::PAGE_UNREADABLE, "{$url} answered HTTP {$page->status()}.");
        }

        $text = self::text($page->body());
        if (mb_strlen($text) < self::MIN_CHARS) {
            throw LinkRejected::because(RaceCatalogErrorCode::PAGE_EMPTY, "{$url} has no readable text (drawn by JavaScript).");
        }

        return $text;
    }

    public static function text(string $html): string
    {
        preg_match_all('#<script[^>]+application/ld\+json[^>]*>(.*?)</script>#is', $html, $ld);
        $title = preg_match('#<title[^>]*>(.*?)</title>#is', $html, $t) === 1 ? $t[1] : '';
        $body = (string) preg_replace('#<(script|style|noscript|svg|head)\b.*?</\1>#is', ' ', $html);
        $body = (string) preg_replace('#<(br|/p|/div|/li|/h\d|/tr)\b[^>]*>#i', "\n", $body);
        $text = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace(['/[ \t\x{00A0}]+/u', '/\s*\n\s*/'], [' ', "\n"], $text);
        $structured = trim(implode("\n", $ld[1]));

        return mb_substr(trim("Titre : ".html_entity_decode(trim($title))."\n".($structured !== '' ? "Données structurées : {$structured}\n" : '')."\n".trim($text)), 0, self::MAX_CHARS);
    }
}
