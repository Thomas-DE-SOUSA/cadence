/**
 * A web search for the race's courses on Tracedetrail. Its own search is a map
 * with no address to link to, so the search goes through DuckDuckGo, limited to
 * the site: the athlete then copies the course link back into Cadence.
 */
export function tracedetrailSearchUrl(raceName: string, date: string): string {
    const q = `site:tracedetrail.fr ${raceName} ${date.slice(0, 4)}`;
    return `https://duckduckgo.com/?q=${encodeURIComponent(q)}`;
}
