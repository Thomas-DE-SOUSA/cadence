import type { FilterChip } from '../components/RaceFilterBar';
import { KIND_LABEL } from './format';
import type { RaceSearchCriteria } from './types';

const shortDate = (iso: string) => new Date(iso).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' });

export function chipsOf(c: RaceSearchCriteria): FilterChip[] {
    const f: FilterChip[] = [];
    if (c.from || c.to)
        f.push({
            key: 'dates',
            label: c.from && c.to ? `${shortDate(c.from)} → ${shortDate(c.to)}` : c.from ? `Dès le ${shortDate(c.from)}` : `Jusqu'au ${shortDate(c.to!)}`,
        });
    if (c.minDistanceKm !== null || c.maxDistanceKm !== null)
        f.push({ key: 'distance', label: c.maxDistanceKm === null ? `${c.minDistanceKm} km +` : `${c.minDistanceKm ?? 0}–${Math.round(c.maxDistanceKm)} km` });
    if (c.maxElevationGain !== null) f.push({ key: 'gain', label: `D+ ≤ ${c.maxElevationGain} m` });
    for (const k of c.kinds) f.push({ key: `kind:${k}`, label: KIND_LABEL[k] });
    if (c.openOnly) f.push({ key: 'open', label: 'Ouvertes' });
    if (c.includePast) f.push({ key: 'past', label: 'Avec passées' });
    return f;
}

export function clearChip(c: RaceSearchCriteria, key: string): RaceSearchCriteria {
    if (key.startsWith('kind:')) return { ...c, kinds: c.kinds.filter((k) => `kind:${k}` !== key) };
    const patches: Record<string, Partial<RaceSearchCriteria>> = {
        dates: { from: null, to: null },
        distance: { minDistanceKm: null, maxDistanceKm: null },
        gain: { maxElevationGain: null },
        open: { openOnly: false },
        past: { includePast: false },
    };
    return { ...c, ...patches[key] };
}

/** Criteria with every filter off — keeps where and how far. */
export function withoutFilters(c: RaceSearchCriteria): RaceSearchCriteria {
    return { ...c, from: null, to: null, kinds: [], minDistanceKm: null, maxDistanceKm: null, maxElevationGain: null, openOnly: false, includePast: false };
}

/** The search as URL query parameters (the backend contract of GET /races). */
export function toQuery(c: RaceSearchCriteria, origin: { lat: number; lon: number } | null): Record<string, string> {
    const q: Record<string, string> = {};
    if (origin) {
        q.lat = origin.lat.toFixed(5);
        q.lon = origin.lon.toFixed(5);
    }
    if (c.originLabel) q.place = c.originLabel;
    q.radius = String(c.radiusKm);
    if (c.query.trim()) q.q = c.query.trim();
    if (c.from) q.from = c.from;
    if (c.to) q.to = c.to;
    if (c.minDistanceKm !== null) q.min = String(Math.floor(c.minDistanceKm));
    if (c.maxDistanceKm !== null) q.max = String(Math.ceil(c.maxDistanceKm));
    if (c.maxElevationGain !== null) q.dplus = String(c.maxElevationGain);
    if (c.kinds.length) q.kinds = c.kinds.join(',');
    if (c.openOnly) q.open = '1';
    if (c.includePast) q.past = '1';
    return q;
}
