/**
 * Storybook fixtures — a made-up 26.5 km trail shaped like the St Valentin
 * course (rolling, one real climb around km 23). Paces follow the same rules as
 * the server's RacePacing: slower uphill, faster downhill, held-back start,
 * quicker finish, scaled to land on the target.
 */
import type { PaceSlice, RacePlanData, RunSplit } from '../domain';

const DISTANCE = 26_550;

/** A loop in the countryside (fictional), with its altitude. */
function makeProfile(): { d: number; e: number; lat: number; lon: number }[] {
    const pts: { d: number; e: number; lat: number; lon: number }[] = [];
    const [lat0, lon0] = [47.552, -2.557];
    for (let d = 0; d <= DISTANCE; d += 75) {
        const t = d / DISTANCE;
        const rolling = 9 * Math.sin(t * 2 * Math.PI * 7) + 5 * Math.sin(t * 2 * Math.PI * 17 + 1);
        const climb = 40 / (1 + Math.exp(-(d - 22_500) / 260)) - 40 / (1 + Math.exp(-(d - 24_600) / 380));
        const a = t * 2 * Math.PI;
        const r = 0.032 * (1 + 0.22 * Math.sin(a * 3 + 1));
        pts.push({
            d,
            e: 32 + rolling + climb + 6 * Math.sin(t * Math.PI),
            lat: lat0 + r * Math.sin(a),
            lon: lon0 + (r * (1 - Math.cos(a))) / Math.cos((lat0 * Math.PI) / 180),
        });
    }
    return pts;
}

export function paceFromProfile(profile: { d: number; e: number }[], distance: number, target: number, flat = false): PaceSlice[] {
    const raw: Omit<PaceSlice, 'elapsedSeconds'>[] = [];
    for (let from = 0; from < distance; from += 1000) {
        const to = Math.min(from + 1000, distance);
        let gain = 0;
        let loss = 0;
        for (let i = 1; i < profile.length && !flat; i++) {
            if (profile[i].d <= from || profile[i - 1].d >= to) continue;
            const diff = profile[i].e - profile[i - 1].e;
            if (diff > 0) gain += diff;
            else loss -= diff;
        }
        const grade = ((gain - loss) / (to - from)) * 100;
        let factor = grade > 0 ? 1 + 0.035 * Math.min(grade, 15) : 1 - 0.018 * Math.min(-grade, 8);
        let note = grade >= 2 ? "Montée : garder l'effort, pas l'allure" : grade <= -2 ? 'Descente : se laisser aller' : '';
        if (from < distance * 0.12) {
            factor *= 1.025;
            note ||= 'Départ retenu';
        } else if (from >= distance * 0.8) {
            factor *= 0.985;
            note ||= 'Finir plus vite si tout va bien';
        }
        raw.push({ fromMeters: from, toMeters: to, paceSecondsPerKm: factor, gainMeters: Math.round(gain), lossMeters: Math.round(loss), note });
    }
    const units = raw.reduce((t, s) => t + s.paceSecondsPerKm * ((s.toMeters - s.fromMeters) / 1000), 0);
    const scale = target / units;
    let elapsed = 0;
    return raw.map((s) => {
        const pace = s.paceSecondsPerKm * scale;
        elapsed += pace * ((s.toMeters - s.fromMeters) / 1000);
        return { ...s, paceSecondsPerKm: pace, elapsedSeconds: elapsed };
    });
}

const PROFILE = makeProfile();
const TARGET = 2 * 3600 + 15 * 60;
const gain = Math.round(PROFILE.reduce((t, p, i) => t + (i && p.e > PROFILE[i - 1].e ? p.e - PROFILE[i - 1].e : 0), 0));
const h = (hh: number, mm: number) => hh * 3600 + mm * 60;

export const planStValentin: RacePlanData = {
    programId: 'p-1',
    label: 'St Valentin Forever Run 26 km',
    distanceMeters: DISTANCE,
    gainMeters: gain,
    targetSeconds: TARGET,
    raceDate: '2027-02-13',
    startTime: '09:30',
    profiled: true,
    kilometres: paceFromProfile(PROFILE, DISTANCE, TARGET),
    locks: {},
    markers: [{ id: 'm-aid', atMeters: 13_000, kind: 'AID', label: 'Ravito 1 : eau + coca' }],
    profile: PROFILE,
    realistic: {
        lowSeconds: h(2, 9),
        highSeconds: h(2, 21),
        basis: ['10 km en 42:35 (19 août)', 'sortie longue de 20 km à 5:31/km (31 janv.)', 'tempo 8 km à 4:52/km (24 janv.)'],
        history: [
            { week: '4 janv.', lowSeconds: h(2, 17), highSeconds: h(2, 33) },
            { week: '11 janv.', lowSeconds: h(2, 15), highSeconds: h(2, 30) },
            { week: '18 janv.', lowSeconds: h(2, 13), highSeconds: h(2, 27) },
            { week: '25 janv.', lowSeconds: h(2, 10), highSeconds: h(2, 23) },
            { week: '1 févr.', lowSeconds: h(2, 9), highSeconds: h(2, 21) },
        ],
        keySessions: [
            { date: '31 janv.', title: 'Sortie longue 20 km', detail: '5:31/km, FC moyenne 152 : endurance validée pour 26 km', effect: 'UP' },
            { date: '24 janv.', title: 'Tempo 8 km', detail: '4:52/km tenu jusqu’au bout, plus vite que l’allure course', effect: 'UP' },
            { date: '17 janv.', title: 'Sortie longue 16 km', detail: '3 derniers km à 4:58 : allure course confirmée', effect: 'STEADY' },
            { date: '10 janv.', title: 'Semaine écourtée', detail: '2 séances sur 4 (rhume) : l’estimation a stagné', effect: 'DOWN' },
        ],
    },
    heartRate: { low: 162, high: 170 },
    conditions: { mud: 0, wind: 0 },
    weather: {
        kind: 'NORMALS',
        tMin: 3,
        tMax: 9,
        rainChance: 45,
        wind: 19,
        years: 10,
        advice: ['Coupe-vent fin au départ, à retirer après 2 km.', 'Gants et manchettes si moins de 5°.'],
    },
    gelEveryMinutes: 40,
    actual: null,
};

export const planAmbitious: RacePlanData = {
    ...planStValentin,
    targetSeconds: h(2, 3),
    kilometres: paceFromProfile(PROFILE, DISTANCE, h(2, 3)),
};

export const planCautious: RacePlanData = {
    ...planStValentin,
    targetSeconds: h(2, 30),
    kilometres: paceFromProfile(PROFILE, DISTANCE, h(2, 30)),
};

export const planCustomised: RacePlanData = {
    ...planStValentin,
    locks: { 22_000: 6 * 60, 0: 5 * 60 + 15 },
    markers: [
        { id: 'm-aid', atMeters: 13_000, kind: 'AID', label: 'Ravito 1 : eau + coca' },
        { id: 'm-aid2', atMeters: 20_500, kind: 'AID', label: 'Ravito 2 : eau' },
        { id: 'm-watch', atMeters: 21_800, kind: 'WATCH', label: 'Pied de la côte : raccourcir la foulée' },
    ],
};

export const planMuddy: RacePlanData = {
    ...planStValentin,
    conditions: { mud: 2, wind: 1 },
    weather: {
        kind: 'FORECAST',
        tMin: 4,
        tMax: 8,
        rainChance: 80,
        wind: 32,
        advice: ['Pluie la veille et le matin : chemins gras.', 'Chaussures à crampons conseillées.'],
    },
};

export const planNoGpx: RacePlanData = {
    ...planStValentin,
    profiled: false,
    gainMeters: 0,
    profile: [],
    kilometres: paceFromProfile([], DISTANCE, TARGET, true),
};

export const planNoData: RacePlanData = { ...planStValentin, realistic: null, heartRate: null, startTime: null, weather: null };

/** The race as run: started too fast, paid on the climb, faded a little. */
export const actualRun: RunSplit[] = (() => {
    let elapsed = 0;
    return planStValentin.kilometres.map((k, i) => {
        const km = i + 1;
        const delta = km <= 3 ? -14 : km === 23 || km === 24 ? 26 : km >= 22 ? 12 : km >= 15 ? 4 : -2;
        const pace = k.paceSecondsPerKm + delta + ((km * 7) % 5) - 2;
        elapsed += pace * ((k.toMeters - k.fromMeters) / 1000);
        return {
            fromMeters: k.fromMeters,
            toMeters: k.toMeters,
            paceSecondsPerKm: pace,
            elapsedSeconds: elapsed,
            heartRate: 160 + Math.min(14, Math.round(km / 2)),
        };
    });
})();
