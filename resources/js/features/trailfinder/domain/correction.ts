import type { CorrectableEvent, RaceCorrectionValues } from '../views/CorrectRaceDialog';
import type { RaceDetail } from './types';

/** The correction form as the race is now. */
export function correctionValuesOf(race: RaceDetail): RaceCorrectionValues {
    return {
        name: race.name,
        date: race.date,
        city: race.city,
        officialUrl: race.officialUrl ?? '',
        registrationUrl: race.registrationUrl ?? '',
        events: race.events.map((e) => ({
            key: e.id,
            name: e.name,
            distanceKm: String(Math.round(e.distanceMeters / 100) / 10),
            elevationGain: e.elevationGainMeters === null ? '' : String(e.elevationGainMeters),
        })),
    };
}

/** Applies one form change ("name", "<event key>.distanceKm"…). */
export function withCorrection(v: RaceCorrectionValues, field: string, value: string): RaceCorrectionValues {
    const dot = field.indexOf('.');
    if (dot === -1) return { ...v, [field]: value };
    const key = field.slice(0, dot);
    const prop = field.slice(dot + 1) as keyof CorrectableEvent;
    return { ...v, events: v.events.map((e) => (e.key === key ? { ...e, [prop]: value } : e)) };
}

const eventsKey = (events: CorrectableEvent[]) => JSON.stringify(events.map((e) => [e.name.trim(), Number(e.distanceKm), e.elevationGain.trim()]));

/** Only what changed, in the shape PATCH /races/{raceId}/{date} takes. */
export function correctionPayload(before: RaceCorrectionValues, after: RaceCorrectionValues): Record<string, unknown> {
    const out: Record<string, unknown> = {};
    if (after.name.trim() !== before.name) out.name = after.name.trim();
    if (after.date !== before.date) out.date = after.date;
    if (after.city.trim() !== before.city) out.city = after.city.trim();
    if (after.officialUrl.trim() !== before.officialUrl) out.official_url = after.officialUrl.trim() || null;
    if (after.registrationUrl.trim() !== before.registrationUrl) out.registration_url = after.registrationUrl.trim() || null;
    if (eventsKey(after.events) !== eventsKey(before.events)) {
        out.events = after.events.map((e) => ({
            name: e.name.trim(),
            distance_km: e.distanceKm.replace(',', '.'),
            elevation_gain: e.elevationGain.trim() === '' ? null : Number(e.elevationGain),
        }));
    }
    return out;
}
