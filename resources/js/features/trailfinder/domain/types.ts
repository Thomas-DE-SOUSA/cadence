/**
 * Trailfinder contract types — what the backend (`RaceCatalog` context) will
 * send to the views. Mock-first: the Storybook fixtures shape these before any
 * endpoint exists.
 */

export type RaceKind = 'ROAD' | 'TRAIL' | 'ULTRA' | 'CROSS';

export type RegistrationStatus = 'OPEN' | 'NOT_OPEN' | 'CLOSED' | 'FULL' | 'UNKNOWN';

/** A point of a track: cumulative distance (m), elevation (m), lat, lon. */
export interface TrackPoint {
    d: number;
    e: number;
    lat: number;
    lon: number;
}

/** One event of an edition (e.g. the 25 km of the 2027 edition). */
export interface RaceEventSummary {
    id: string;
    name: string;
    kind: RaceKind;
    distanceMeters: number;
    elevationGainMeters: number | null;
    priceEuros: number | null;
    hasTrack: boolean;
}

/** One row of the search list / one marker of the map. */
export interface RaceSummary {
    raceId: string;
    editionId: string;
    name: string;
    date: string; // ISO date
    city: string;
    department: string;
    lat: number;
    lon: number;
    distanceFromOriginMeters: number;
    registration: RegistrationStatus;
    events: RaceEventSummary[];
    isPast: boolean;
    /** The athlete ran it (a GPX is attached to one of its events). */
    participated: boolean;
    /** The athlete already targets it (a training program exists). */
    targeted: boolean;
}

export interface SourceRef {
    name: string;
    url: string | null;
    readAt: string | null; // ISO datetime
}

/** The athlete's own run on a past edition, imported as an Activity. */
export interface Participation {
    activityId: string;
    eventName: string;
    movingSeconds: number;
    distanceMeters: number;
    /** D+ of the run as recorded (absent in old mock-ups: computed from the track). */
    elevationGainMeters?: number | null;
    track: TrackPoint[];
}

export interface EditionSummary {
    editionId: string;
    year: number;
    date: string;
    isPast: boolean;
    participation: Participation | null;
}

export interface RaceEventDetail extends RaceEventSummary {
    track: TrackPoint[];
    /** Length of the attached GPX, when there is one (may differ from the announced distance). */
    trackDistanceMeters?: number | null;
    /** Credit for a GPX fetched from a link. */
    trackSource?: { name: string; url: string | null } | null;
    startTime: string | null; // "09:30"
}

export interface RaceDetail {
    raceId: string;
    /** The athlete follows this edition (alerts). */
    followed?: boolean;
    editionId: string;
    name: string;
    date: string;
    city: string;
    department: string;
    lat: number;
    lon: number;
    officialUrl: string | null;
    registrationUrl: string | null;
    registration: RegistrationStatus;
    registrationOpensAt: string | null;
    isPast: boolean;
    targeted: boolean;
    /** The Cadence program that targets this race, when there is one. */
    programId: string | null;
    events: RaceEventDetail[];
    editions: EditionSummary[];
    sources: SourceRef[];
    /** Fields corrected by hand — the nightly sync never overwrites them. */
    lockedFields: string[];
    /** The athlete may edit the shared catalogue (add a GPX…). */
    canEdit?: boolean;
    /** My runs around this past edition's day, when I have not said I ran it. */
    candidates?: { activityId: string; date: string; distanceMeters: number; movingSeconds: number }[];
}

/** Search criteria. The origin is an address typed by the athlete. */
export interface RaceSearchCriteria {
    query: string;
    originLabel: string;
    radiusKm: number;
    from: string | null;
    to: string | null;
    minDistanceKm: number | null;
    maxDistanceKm: number | null;
    maxElevationGain: number | null;
    kinds: RaceKind[];
    openOnly: boolean;
    includePast: boolean;
}

export type SyncState = 'OK' | 'WARNING' | 'ERROR' | 'RUNNING' | 'NEVER';

export interface SourceStatus {
    key: string;
    name: string;
    description: string;
    enabled: boolean;
    state: SyncState;
    lastRunAt: string | null;
    lastRunSeconds: number | null;
    added: number;
    updated: number;
    errors: number;
    racesTotal: number;
    /** Is the source still feeding the catalogue? */
    health?: 'OK' | 'WARNING' | 'FAILING';
    problems?: string[];
}

export interface SyncRunRow {
    id: string;
    /** The source this pass read, when passes are listed per source. */
    source?: string;
    startedAt: string;
    trigger: 'NIGHTLY' | 'MANUAL';
    durationSeconds: number;
    added: number;
    updated: number;
    merged: number;
    errors: number;
    state: SyncState;
}

/** What the AI extracted from an organizer page, before the athlete validates it. */
export interface ExtractedRace {
    url: string;
    name: string;
    date: string;
    city: string;
    department: string;
    events: RaceEventSummary[];
    confidence: 'HIGH' | 'MEDIUM' | 'LOW';
    duplicateOf: { raceId?: string; name: string; date: string } | null;
}
