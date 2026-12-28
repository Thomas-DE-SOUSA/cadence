/**
 * What the race plan derives from the paced kilometres — pure functions:
 * effort (flat-equivalent pace, heart rate), conditions, nutrition, scenarios,
 * sections, clock times, and the after-race review.
 */
import { type Conditions, type Marker, type PaceSlice, type RunSplit, signedPace } from './domain';

const lengthKm = (s: { fromMeters: number; toMeters: number }) => (s.toMeters - s.fromMeters) / 1000;

/** Net grade of a slice, in %. */
export const gradeOf = (s: PaceSlice) => ((s.gainMeters - s.lossMeters) / (s.toMeters - s.fromMeters)) * 100;

/** The server's slope factor (RacePacing): +3.5 % per % of climb, −1.8 % per % of descent. */
export function slopeFactor(grade: number): number {
    return grade > 0 ? 1 + 0.035 * Math.min(grade, 15) : 1 - 0.018 * Math.min(-grade, 8);
}

/** The pace this kilometre is worth on the flat, at the same effort. */
export const flatPace = (s: PaceSlice) => s.paceSecondsPerKm / slopeFactor(gradeOf(s));

/**
 * Heart-rate band for a slice: the race-effort band, a little higher uphill,
 * lower downhill, and drifting up over the last quarter.
 */
export function heartRateFor(s: PaceSlice, band: { low: number; high: number }, distanceMeters: number): [number, number] {
    const shift = Math.max(-6, Math.min(5, Math.round(gradeOf(s) * 2))) + (s.fromMeters >= distanceMeters * 0.75 ? 2 : 0);
    return [band.low + shift, band.high + shift];
}

/** How much the conditions slow the same effort: mud +3 / +7 %, wind +2 %. */
export const conditionsFactor = (c: Conditions) => [1, 1.03, 1.07][c.mud] * (c.wind ? 1.02 : 1);

export const MUD_LABELS = ['Sec', 'Un peu de boue', 'Très boueux'] as const;
export const WIND_LABELS = ['Calme', 'Venteux'] as const;

/** Distance reached after `seconds` of running, read from the slices' clock. */
export function metersAt(slices: PaceSlice[], seconds: number): number {
    let start = 0;
    for (const s of slices) {
        if (seconds <= s.elapsedSeconds) {
            const into = (seconds - start) / (s.elapsedSeconds - start);
            return Math.round(s.fromMeters + into * (s.toMeters - s.fromMeters));
        }
        start = s.elapsedSeconds;
    }
    return slices[slices.length - 1]?.toMeters ?? 0;
}

/** Clock time after `seconds` from a "09:30" start. */
export function clockOfDay(start: string, seconds: number): string {
    const [h, m] = start.split(':').map((x) => parseInt(x, 10) || 0);
    const total = Math.round(h * 60 + m + seconds / 60);
    return `${Math.floor(total / 60) % 24}h${String(total % 60).padStart(2, '0')}`;
}

export interface NutritionPlan {
    gels: Marker[];
    carbsPerHour: number;
}

/**
 * One gel every `everyMinutes` (25 g of carbs each), from the first interval
 * until 10 minutes before the finish — placed on the course as markers.
 */
export function nutritionPlan(slices: PaceSlice[], everyMinutes: number): NutritionPlan {
    const finish = slices[slices.length - 1]?.elapsedSeconds ?? 0;
    if (everyMinutes <= 0 || finish === 0) return { gels: [], carbsPerHour: 0 };
    const gels: Marker[] = [];
    for (let t = everyMinutes * 60; t < finish - 10 * 60; t += everyMinutes * 60) {
        const n = gels.length + 1;
        const hours = Math.floor(t / 3600);
        const minutes = Math.round((t % 3600) / 60);
        gels.push({
            id: `auto-gel-${n}`,
            atMeters: metersAt(slices, t),
            kind: 'GEL',
            label: `Gel n°${n} (${hours ? `${hours}h${String(minutes).padStart(2, '0')}` : `${minutes} min`})`,
        });
    }
    return { gels, carbsPerHour: Math.round((gels.length * 25) / (finish / 3600)) };
}

export interface Scenario {
    key: 'GOOD' | 'TARGET' | 'HARD';
    label: string;
    seconds: number;
}

/** Good day (−3.5 %), the target, hard day (+8 %). */
export const scenarios = (target: number): Scenario[] => [
    { key: 'GOOD', label: 'Bonne journée', seconds: Math.round((target * 0.965) / 60) * 60 },
    { key: 'TARGET', label: 'Objectif', seconds: target },
    { key: 'HARD', label: 'Journée difficile', seconds: Math.round((target * 1.08) / 60) * 60 },
];

/**
 * The course cut into the sections a trail runner thinks in: every climb
 * (consecutive kilometres at 2 % or more) is one, and aid stations split the
 * rest. Paces are weighted by distance.
 */
export function sections(slices: PaceSlice[], markers: Marker[]): PaceSlice[] {
    const aids = markers.filter((m) => m.kind === 'AID');
    const out: PaceSlice[] = [];
    const climbing = (s: PaceSlice) => gradeOf(s) >= 2;
    for (const s of slices) {
        const last = out[out.length - 1];
        const crossesAid = last && aids.some((a) => a.atMeters > last.fromMeters && a.atMeters <= s.fromMeters);
        const sameKind = last && climbing(s) === (last.name?.startsWith('Côte') ?? false);
        if (last && sameKind && !crossesAid) {
            const a = lengthKm(last);
            const b = lengthKm(s);
            last.paceSecondsPerKm = (last.paceSecondsPerKm * a + s.paceSecondsPerKm * b) / (a + b);
            last.toMeters = s.toMeters;
            last.elapsedSeconds = s.elapsedSeconds;
            last.gainMeters += s.gainMeters;
            last.lossMeters += s.lossMeters;
            last.locked = last.locked || s.locked;
        } else {
            out.push({ ...s, name: climbing(s) ? 'Côte' : '' });
        }
    }
    // A leftover under 1 km (the last few hundred metres) joins the section before it.
    for (let i = out.length - 1; i > 0; i--) {
        if (lengthKm(out[i]) >= 1) continue;
        const [prev, cur] = [out[i - 1], out[i]];
        const a = lengthKm(prev);
        const b = lengthKm(cur);
        prev.paceSecondsPerKm = (prev.paceSecondsPerKm * a + cur.paceSecondsPerKm * b) / (a + b);
        prev.toMeters = cur.toMeters;
        prev.elapsedSeconds = cur.elapsedSeconds;
        prev.gainMeters += cur.gainMeters;
        prev.lossMeters += cur.lossMeters;
        out.splice(i, 1);
    }
    const end = slices[slices.length - 1]?.toMeters ?? 0;
    const placeAt = (m: number) => {
        if (m === 0) return 'Départ';
        if (m >= end) return 'Arrivée';
        const aid = aids.find((a) => Math.abs(a.atMeters - m) <= 1000);
        return aid ? aid.label.split(':')[0].trim() : `km ${Math.round(m / 1000)}`;
    };
    return out.map((s) => ({
        ...s,
        name:
            s.name === 'Côte'
                ? `Côte du km ${Math.ceil(s.fromMeters / 1000 + 0.01)}${lengthKm(s) > 1 ? ` au km ${Math.ceil(s.toMeters / 1000)}` : ''}`
                : `${placeAt(s.fromMeters)} → ${placeAt(s.toMeters)}`,
        note: s.name === 'Côte' ? "Garder l'effort, pas l'allure" : '',
    }));
}

export interface ReviewRow {
    fromMeters: number;
    toMeters: number;
    planned: number;
    actual: number;
    /** Actual minus planned, s/km (+ = slower than planned). */
    delta: number;
    heartRate: number | null;
}

export interface Review {
    rows: ReviewRow[];
    plannedSeconds: number;
    actualSeconds: number;
    lessons: string[];
}

/** The race as run against the plan, kilometre by kilometre, and what it teaches. */
export function review(plan: PaceSlice[], actual: RunSplit[]): Review {
    const rows: ReviewRow[] = plan.map((p, i) => {
        const a = actual[i];
        return {
            fromMeters: p.fromMeters,
            toMeters: p.toMeters,
            planned: p.paceSecondsPerKm,
            actual: a?.paceSecondsPerKm ?? p.paceSecondsPerKm,
            delta: (a?.paceSecondsPerKm ?? p.paceSecondsPerKm) - p.paceSecondsPerKm,
            heartRate: a?.heartRate ?? null,
        };
    });
    const avg = (rs: ReviewRow[]) => (rs.length ? rs.reduce((t, r) => t + r.delta, 0) / rs.length : 0);
    const fmt = (s: number) => `${signedPace(s)}/km`;
    const lessons: string[] = [];
    const start = avg(rows.slice(0, 3));
    if (start < -5) lessons.push(`Départ trop rapide : ${fmt(start)} sur les 3 premiers km.`);
    else if (start > 8) lessons.push(`Départ trop prudent : ${fmt(start)} sur les 3 premiers km.`);
    const climbs = rows.filter((_, i) => gradeOf(plan[i]) >= 2);
    if (climbs.length && avg(climbs) > 10) lessons.push(`Les côtes ont coûté plus que prévu : ${fmt(avg(climbs))}. À travailler : côtes et renfo.`);
    const finish = avg(rows.slice(-5));
    if (finish > 10) lessons.push(`Fin difficile : ${fmt(finish)} sur les 5 derniers km. Plus de sorties longues, ou un départ plus calme.`);
    else if (finish < -3) lessons.push(`Belle fin de course : ${fmt(finish)} sur les 5 derniers km.`);
    const worst = rows.reduce((w, r) => (r.delta > w.delta ? r : w), rows[0]);
    if (worst && worst.delta > 15) lessons.push(`Le km le plus coûteux : km ${Math.ceil(worst.toMeters / 1000)} (${fmt(worst.delta)}).`);
    return {
        rows,
        plannedSeconds: plan[plan.length - 1]?.elapsedSeconds ?? 0,
        actualSeconds: actual[actual.length - 1]?.elapsedSeconds ?? 0,
        lessons,
    };
}
