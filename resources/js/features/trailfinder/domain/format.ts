/** Pure formatting helpers for Trailfinder. No framework, no side effects. */
import type { RaceEventSummary, RaceKind, RegistrationStatus, SyncState, TrackPoint } from './types';

export const KIND_LABEL: Record<RaceKind, string> = {
    ROAD: 'Route',
    TRAIL: 'Trail',
    ULTRA: 'Ultra',
    CROSS: 'Cross',
};

export const REGISTRATION_LABEL: Record<RegistrationStatus, string> = {
    OPEN: 'Inscriptions ouvertes',
    NOT_OPEN: 'Pas encore ouvertes',
    CLOSED: 'Inscriptions closes',
    FULL: 'Complet',
    UNKNOWN: 'Inscriptions ?',
};

export const SYNC_STATE_LABEL: Record<SyncState, string> = {
    OK: 'OK',
    WARNING: 'Avertissements',
    ERROR: 'En erreur',
    RUNNING: 'En cours',
    NEVER: 'Jamais lancée',
};

/** "25 km", "10 km", "42,2 km". */
export function formatKm(meters: number): string {
    const km = meters / 1000;
    return `${km.toLocaleString('fr-FR', { maximumFractionDigits: km < 50 && km % 1 !== 0 ? 1 : 0 })} km`;
}

/** "1 250 m D+" or "—" when unknown. */
export function formatGain(meters: number | null): string {
    return meters === null ? '— D+' : `${meters.toLocaleString('fr-FR')} m D+`;
}

/**
 * A road race rarely publishes its D+, and a missing figure there is no gap to fill:
 * only a trail (or cross, ultra) without D+ shows the "—".
 */
export function gainMissingMatters(kind: string): boolean {
    return kind !== 'ROAD';
}

/** "10 km", "21 km · 650 m D+", or "21 km · — D+" for a trail whose D+ is unknown. */
export function eventFigures(e: { distanceMeters: number; elevationGainMeters: number | null; kind: string }): string {
    if (e.elevationGainMeters === null && !gainMissingMatters(e.kind)) return formatKm(e.distanceMeters);
    return `${formatKm(e.distanceMeters)} · ${formatGain(e.elevationGainMeters)}`;
}

/** "12 km" away from the origin; "< 1 km" when very close. */
export function formatAway(meters: number): string {
    return meters < 1000 ? '< 1 km' : `${Math.round(meters / 1000)} km`;
}

/** "dim. 14 mars 2027". */
export function formatRaceDate(iso: string): string {
    return new Date(iso).toLocaleDateString('fr-FR', {
        weekday: 'short',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

/** Compact calendar badge parts: { day: "14", month: "MARS" }. */
export function dateBadge(iso: string): { day: string; month: string } {
    const d = new Date(iso);
    return {
        day: String(d.getDate()),
        month: d.toLocaleDateString('fr-FR', { month: 'short' }).replace('.', '').toUpperCase(),
    };
}

/** "il y a 3 h", "hier", "le 12 déc." — for sync timestamps. */
export function formatAgo(iso: string, now: Date): string {
    const minutes = Math.round((now.getTime() - new Date(iso).getTime()) / 60000);
    if (minutes < 1) return "à l'instant";
    if (minutes < 60) return `il y a ${minutes} min`;
    const hours = Math.round(minutes / 60);
    if (hours < 24) return `il y a ${hours} h`;
    if (hours < 48) return 'hier';
    return `le ${new Date(iso).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' })}`;
}

/** Event distances of a race, as "10 · 25 · 50 km". */
export function eventsDistances(events: RaceEventSummary[]): string {
    const kms = [...events].sort((a, b) => a.distanceMeters - b.distanceMeters).map((e) => formatKm(e.distanceMeters).replace(' km', ''));
    return `${kms.join(' · ')} km`;
}

/** Total positive elevation of a track (m), ignoring sub-metre noise. */
export function trackGain(track: TrackPoint[]): number {
    let gain = 0;
    for (let i = 1; i < track.length; i++) {
        const delta = track[i].e - track[i - 1].e;
        if (delta > 0.5) gain += delta;
    }
    return Math.round(gain);
}

/** "dans 57 jours", "demain", "aujourd'hui", "il y a 10 mois". */
export function formatCountdown(raceIso: string, todayIso: string): string {
    const days = Math.round((new Date(raceIso).getTime() - new Date(todayIso).getTime()) / 86400000);
    if (days === 0) return "aujourd'hui";
    if (days === 1) return 'demain';
    if (days > 1) return days < 60 ? `dans ${days} jours` : `dans ${Math.round(days / 30)} mois`;
    const ago = -days;
    return ago < 60 ? `il y a ${ago} jours` : ago < 365 ? `il y a ${Math.round(ago / 30)} mois` : `il y a ${Math.round(ago / 365)} an${ago >= 730 ? 's' : ''}`;
}
