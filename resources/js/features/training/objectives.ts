/** Objectives of a program: contract types and pure helpers (no React). */

export interface ObjectiveTarget {
    type: string;
    label: string;
    distanceMeters: number | null;
    seconds: number | null;
    paceSecondsPerKm: number | null;
    count: number | null;
}

/** One objective as typed in the editor (text fields). */
export interface ObjectiveRow {
    type: string;
    label: string;
    distance_km: string;
    time: string;
    pace: string;
    count: string;
}

export const OBJECTIVE_TYPES: { value: string; label: string; hint: string }[] = [
    { value: 'RACE_TIME', label: 'Chrono course', hint: 'distance + temps' },
    { value: 'PACE_OVER_DISTANCE', label: 'Allure tenue', hint: 'distance + allure' },
    { value: 'LONGEST_RUN', label: 'Sortie longue', hint: 'distance' },
    { value: 'TOTAL_VOLUME', label: 'Volume total', hint: 'distance cumulée' },
    { value: 'SESSION_COUNT', label: 'Nb de séances', hint: 'nombre' },
];

/** Which fields each type uses. */
export const OBJECTIVE_FIELDS: Record<string, ('distance' | 'time' | 'pace' | 'count')[]> = {
    RACE_TIME: ['distance', 'time'],
    PACE_OVER_DISTANCE: ['distance', 'pace'],
    LONGEST_RUN: ['distance'],
    TOTAL_VOLUME: ['distance'],
    SESSION_COUNT: ['count'],
};

/** "2:15:00", "45:30" or "5:05" → seconds. */
export function parseClock(v: string): number {
    return v
        .trim()
        .split(':')
        .reduce((t, p) => t * 60 + (parseInt(p, 10) || 0), 0);
}

export function clock(seconds: number): string {
    const s = Math.round(seconds);
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const r = s % 60;
    return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${String(r).padStart(2, '0')}` : `${m}:${String(r).padStart(2, '0')}`;
}

export const emptyRow = (): ObjectiveRow => ({ type: 'RACE_TIME', label: '', distance_km: '', time: '', pace: '', count: '' });

export function toRow(o: ObjectiveTarget): ObjectiveRow {
    return {
        type: o.type,
        label: o.label,
        distance_km: o.distanceMeters ? String(o.distanceMeters / 1000) : '',
        time: o.seconds ? clock(o.seconds) : '',
        pace: o.paceSecondsPerKm ? clock(o.paceSecondsPerKm) : '',
        count: o.count ? String(o.count) : '',
    };
}

/** The editor's rows as the server expects them; fields the type does not use are dropped. */
export function toPayload(rows: ObjectiveRow[]) {
    return rows.map((o) => {
        const uses = OBJECTIVE_FIELDS[o.type] ?? [];
        return {
            type: o.type,
            label: o.label.trim(),
            target_distance_meters: uses.includes('distance') && o.distance_km ? Math.round(parseFloat(o.distance_km.replace(',', '.')) * 1000) : null,
            target_seconds: uses.includes('time') && o.time ? parseClock(o.time) : null,
            target_pace_seconds_per_km: uses.includes('pace') && o.pace ? parseClock(o.pace) : null,
            target_count: uses.includes('count') && o.count ? parseInt(o.count, 10) : null,
        };
    });
}

/** "26,55 km · 2:15:00 · 5:05/km" — what the objective asks, in one line. */
export function targetLine(o: ObjectiveTarget): string {
    const parts: string[] = [];
    if (o.distanceMeters) parts.push(`${(o.distanceMeters / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 2 })} km`);
    if (o.seconds) parts.push(clock(o.seconds));
    const pace = o.paceSecondsPerKm ?? (o.seconds && o.distanceMeters ? o.seconds / (o.distanceMeters / 1000) : null);
    if (pace) parts.push(`${clock(pace)}/km`);
    if (o.count) parts.push(`${o.count} séances`);
    return parts.join(' · ');
}
