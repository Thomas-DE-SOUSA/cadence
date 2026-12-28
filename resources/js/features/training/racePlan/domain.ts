/**
 * Race plan ("Plan de course") — pure client-side model. The server paces the
 * race against the course profile (RacePacing); here the runner reshapes that
 * plan: another target time, a pace fixed by hand on some kilometres, markers
 * (aid stations, gels, watch-outs). The free kilometres absorb the difference
 * so the plan still ends on the target time.
 */

export interface PaceSlice {
    fromMeters: number;
    toMeters: number;
    paceSecondsPerKm: number;
    elapsedSeconds: number;
    gainMeters: number;
    lossMeters: number;
    note: string;
    /** True when the runner fixed this pace by hand. */
    locked?: boolean;
    /** Section name ("Côte du km 23"), in the sections view. */
    name?: string;
}

export type MarkerKind = 'AID' | 'GEL' | 'WATCH';

export interface Marker {
    id: string;
    atMeters: number;
    kind: MarkerKind;
    label: string;
}

export const MARKER_KINDS: { value: MarkerKind; label: string }[] = [
    { value: 'AID', label: 'Ravito' },
    { value: 'GEL', label: 'Gel' },
    { value: 'WATCH', label: 'Vigilance' },
];

/** What the recent runs say the runner can do on this course today. */
export interface RealisticTime {
    lowSeconds: number;
    highSeconds: number;
    /** The runs it was read from, e.g. "10 km en 42:35 (19 août)". */
    basis: string[];
    /** The estimate week after week since the cycle began (oldest first). */
    history: { week: string; lowSeconds: number; highSeconds: number }[];
    /** The sessions that moved it, newest first. */
    keySessions: KeySession[];
}

export interface KeySession {
    date: string;
    title: string;
    detail: string;
    effect: 'UP' | 'DOWN' | 'STEADY';
}

/** One kilometre as actually run (after the race). */
export interface RunSplit {
    fromMeters: number;
    toMeters: number;
    paceSecondsPerKm: number;
    elapsedSeconds: number;
    heartRate: number | null;
}

/** Race-day conditions the runner expects: they slow the same effort down. */
export interface Conditions {
    mud: 0 | 1 | 2;
    wind: 0 | 1;
}

export interface Weather {
    kind: 'FORECAST' | 'NORMALS';
    tMax: number;
    tMin: number;
    rainChance: number;
    wind: number;
    years?: number;
    advice: string[];
}

export interface RacePlanData {
    programId: string;
    label: string;
    distanceMeters: number;
    gainMeters: number;
    targetSeconds: number;
    raceDate: string | null;
    /** "09:30", for the clock time at each point. Null when unknown. */
    startTime: string | null;
    /** Paced against the GPX profile (false: an even effort). */
    profiled: boolean;
    /** The server's plan for `targetSeconds`, kilometre by kilometre. */
    kilometres: PaceSlice[];
    /** Paces fixed by hand, by the kilometre's start (metres). */
    locks: Record<number, number>;
    markers: Marker[];
    /** Course points: distance and altitude in metres, position when known. Empty without GPX. */
    profile: { d: number; e: number; lat?: number; lon?: number }[];
    /** Null until there are enough recent runs. */
    realistic: RealisticTime | null;
    /** Heart-rate band of race effort on the flat, from the athlete's zones. Null without max HR. */
    heartRate: { low: number; high: number } | null;
    conditions: Conditions;
    weather: Weather | null;
    /** Minutes between gels (0 = no automatic nutrition plan). */
    gelEveryMinutes: number;
    /** The race as run, once it is over. */
    actual: RunSplit[] | null;
}

export interface Rebalanced {
    slices: PaceSlice[];
    /** False when the fixed paces leave no sensible pace for the rest. */
    feasible: boolean;
    /** Average change on the free kilometres against the server plan, s/km (+ = slower). */
    freeDeltaSeconds: number;
}

const kmOf = (s: PaceSlice) => (s.toMeters - s.fromMeters) / 1000;

/**
 * Applies the target and the fixed paces: locked kilometres keep their pace,
 * the free ones keep their shape (climbs slower, descents faster) and are all
 * scaled so the total lands on the target.
 */
export function rebalance(base: PaceSlice[], targetSeconds: number, locks: Record<number, number>): Rebalanced {
    let lockedTime = 0;
    let freeTime = 0;
    let freeKm = 0;
    for (const s of base) {
        if (locks[s.fromMeters] !== undefined) lockedTime += locks[s.fromMeters] * kmOf(s);
        else {
            freeTime += s.paceSecondsPerKm * kmOf(s);
            freeKm += kmOf(s);
        }
    }
    const factor = freeTime > 0 ? (targetSeconds - lockedTime) / freeTime : 1;
    const feasible = freeTime === 0 ? Math.abs(lockedTime - targetSeconds) < 1 : factor > 0.6 && factor < 1.6;
    let elapsed = 0;
    const slices = base.map((s) => {
        const locked = locks[s.fromMeters] !== undefined;
        const pace = locked ? locks[s.fromMeters] : s.paceSecondsPerKm * Math.max(factor, 0.6);
        elapsed += pace * kmOf(s);
        return { ...s, paceSecondsPerKm: pace, elapsedSeconds: elapsed, locked };
    });
    const freeDeltaSeconds = freeKm > 0 ? ((factor - 1) * freeTime) / freeKm : 0;
    return { slices, feasible, freeDeltaSeconds };
}

/** Where the target sits against the realistic range. */
export function verdict(targetSeconds: number, r: Pick<RealisticTime, 'lowSeconds' | 'highSeconds'> | null): 'IN_RANGE' | 'AMBITIOUS' | 'CAUTIOUS' | 'UNKNOWN' {
    if (!r) return 'UNKNOWN';
    if (targetSeconds < r.lowSeconds) return 'AMBITIOUS';
    if (targetSeconds > r.highSeconds) return 'CAUTIOUS';
    return 'IN_RANGE';
}

/** Middle of the realistic range, rounded to the minute: the suggested target. */
export const suggestedTarget = (r: RealisticTime) => Math.round((r.lowSeconds + r.highSeconds) / 2 / 60) * 60;

/** Groups kilometres into longer slices (5 km…), paces weighted by distance. */
export function group(slices: PaceSlice[], size: number): PaceSlice[] {
    const out: PaceSlice[] = [];
    for (const s of slices) {
        const last = out[out.length - 1];
        if (last && Math.floor(last.fromMeters / size) === Math.floor(s.fromMeters / size)) {
            const a = kmOf(last);
            const b = kmOf(s);
            last.paceSecondsPerKm = (last.paceSecondsPerKm * a + s.paceSecondsPerKm * b) / (a + b);
            last.toMeters = s.toMeters;
            last.elapsedSeconds = s.elapsedSeconds;
            last.gainMeters += s.gainMeters;
            last.lossMeters += s.lossMeters;
            last.locked = last.locked || s.locked;
        } else {
            out.push({ ...s });
        }
    }
    // A slice's advice follows its overall slope, not its first kilometre's.
    const end = slices[slices.length - 1]?.toMeters;
    return out.map((g) => {
        const grade = ((g.gainMeters - g.lossMeters) / (g.toMeters - g.fromMeters)) * 100;
        const slope = grade >= 2 ? "Montée : garder l'effort, pas l'allure" : grade <= -2 ? 'Descente : se laisser aller' : '';
        return { ...g, note: slope || (g.fromMeters === 0 ? 'Départ retenu' : g.toMeters === end ? 'Finir plus vite si tout va bien' : '') };
    });
}

export const km = (m: number) => (m / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 1 });

/** "km 23" for a kilometre, "20–25" for a longer slice. */
export const sliceLabel = (s: PaceSlice) =>
    s.toMeters - s.fromMeters <= 1000 ? `km ${Math.ceil(s.toMeters / 1000)}` : `${km(s.fromMeters)}–${km(s.toMeters)}`;

/** "+0:07" / "−0:04" for a pace difference in seconds. */
export function signedPace(seconds: number): string {
    const s = Math.round(Math.abs(seconds));
    return `${seconds < 0 ? '−' : '+'}${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}
