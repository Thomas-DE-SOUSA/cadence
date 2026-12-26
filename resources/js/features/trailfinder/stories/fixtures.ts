/**
 * Storybook fixtures — fictional races around Ambon (Morbihan) and in
 * Île-de-France. Names and figures are made up; only the towns are real.
 */
import type {
    EditionSummary,
    ExtractedRace,
    RaceDetail,
    RaceEventSummary,
    RaceKind,
    RaceSearchCriteria,
    RaceSummary,
    SourceStatus,
    SyncRunRow,
    TrackPoint,
} from '../domain/types';

export const NOW = '2026-12-26T18:00:00';
export const AMBON = { lat: 47.5517, lon: -2.5567 };
export const PARIS = { lat: 48.8417, lon: 2.2999 };

/** Deterministic loop track: `km` long, about `gain` m of climbing, around a start point. */
export function makeTrack(lat: number, lon: number, km: number, gain: number, seed = 1): TrackPoint[] {
    const n = 220;
    const radiusDeg = km / (2 * Math.PI) / 111;
    const hills = 3 + (seed % 4);
    const amp = gain / (hills * 2);
    const pts: TrackPoint[] = [];
    for (let i = 0; i <= n; i++) {
        const t = i / n;
        const a = t * 2 * Math.PI;
        const wobble = 1 + 0.18 * Math.sin(a * (2 + (seed % 3)) + seed);
        pts.push({
            d: Math.round(t * km * 1000),
            e: 40 + amp + amp * Math.sin(a * hills + seed) + 6 * Math.sin(a * 17 + seed),
            lat: lat + radiusDeg * wobble * Math.sin(a),
            lon: lon + (radiusDeg * wobble * (1 - Math.cos(a))) / Math.cos((lat * Math.PI) / 180),
        });
    }
    return pts;
}

/** The athlete's own GPX: the official track with GPS noise and a slightly longer distance. */
export function myRunTrack(official: TrackPoint[], seed = 7): TrackPoint[] {
    return official.map((p, i) => ({
        d: Math.round(p.d * 1.012),
        e: p.e + Math.sin(i * 0.7 + seed) * 2,
        lat: p.lat + Math.sin(i * 1.3 + seed) * 0.00012,
        lon: p.lon + Math.cos(i * 1.1 + seed) * 0.00015,
    }));
}

function haversine(a: { lat: number; lon: number }, b: { lat: number; lon: number }): number {
    const R = 6371000;
    const dLat = ((b.lat - a.lat) * Math.PI) / 180;
    const dLon = ((b.lon - a.lon) * Math.PI) / 180;
    const h = Math.sin(dLat / 2) ** 2 + Math.cos((a.lat * Math.PI) / 180) * Math.cos((b.lat * Math.PI) / 180) * Math.sin(dLon / 2) ** 2;
    return 2 * R * Math.asin(Math.sqrt(h));
}

type Seed = [
    name: string,
    city: string,
    dep: string,
    lat: number,
    lon: number,
    date: string,
    kind: RaceKind,
    kms: number[],
    gains: number[],
    reg: RaceSummary['registration'],
];

const SEEDS: Seed[] = [
    ['Trail des Landes de Lanvaux', 'Elven', '56', 47.7322, -2.5891, '2027-03-14', 'TRAIL', [12, 25, 42], [250, 620, 1050], 'OPEN'],
    ['Les Foulées du Golfe', 'Vannes', '56', 47.6582, -2.7608, '2027-04-04', 'ROAD', [5, 10, 21.1], [20, 45, 90], 'OPEN'],
    ['Trail de la Vilaine', 'Muzillac', '56', 47.5536, -2.4806, '2027-02-21', 'TRAIL', [14, 28], [310, 640], 'OPEN'],
    ['Corrida de Questembert', 'Questembert', '56', 47.6608, -2.4528, '2027-01-17', 'ROAD', [10], [70], 'OPEN'],
    ['Trail des Marais', 'Damgan', '56', 47.5192, -2.5772, '2027-05-09', 'TRAIL', [9, 18], [80, 160], 'NOT_OPEN'],
    ["Semi de la Presqu'île", 'Sarzeau', '56', 47.5283, -2.7681, '2027-04-25', 'ROAD', [10, 21.1], [40, 85], 'OPEN'],
    ['Cross de Theix', 'Theix-Noyalo', '56', 47.6283, -2.6567, '2027-01-10', 'CROSS', [4, 8], [30, 60], 'OPEN'],
    ['Ultra des Mégalithes', 'Carnac', '56', 47.5842, -3.0778, '2027-06-12', 'ULTRA', [32, 80], [450, 1100], 'NOT_OPEN'],
    ['Trail du Pays de Redon', 'Redon', '35', 47.6517, -2.0842, '2027-03-28', 'TRAIL', [15, 30], [380, 790], 'FULL'],
    ['10 km de La Roche-Bernard', 'La Roche-Bernard', '56', 47.5197, -2.3011, '2027-05-23', 'ROAD', [10], [95], 'NOT_OPEN'],
    ["Trail de l'Arz", 'Rochefort-en-Terre', '56', 47.6997, -2.3383, '2027-09-19', 'TRAIL', [13, 26, 45], [420, 890, 1480], 'NOT_OPEN'],
    ['Courir à Ambon', 'Ambon', '56', 47.5517, -2.5567, '2027-07-04', 'ROAD', [5, 10], [15, 35], 'NOT_OPEN'],
    ['Trail nocturne de Surzur', 'Surzur', '56', 47.5783, -2.6283, '2027-02-06', 'TRAIL', [11, 21], [190, 360], 'OPEN'],
    ['Marathon de Vannes', 'Vannes', '56', 47.6559, -2.7603, '2027-10-17', 'ROAD', [10, 21.1, 42.2], [60, 140, 290], 'UNKNOWN'],
    ['Trail des Douaniers', 'Arzon', '56', 47.5486, -2.8908, '2027-08-15', 'TRAIL', [16, 33], [240, 510], 'NOT_OPEN'],
    ['Foulées de Malansac', 'Malansac', '56', 47.6789, -2.2958, '2027-06-27', 'ROAD', [10], [110], 'NOT_OPEN'],
    ['Trail de Saint-Gildas', 'Saint-Gildas-de-Rhuys', '56', 47.5014, -2.8392, '2027-04-11', 'TRAIL', [12, 24], [210, 430], 'OPEN'],
    ['Cross du Morbihan', 'Grand-Champ', '56', 47.7583, -2.8433, '2027-01-24', 'CROSS', [6, 10], [50, 90], 'CLOSED'],
    ["Trail de la Ria d'Étel", 'Étel', '56', 47.6567, -3.2, '2027-05-16', 'TRAIL', [14, 27], [190, 380], 'NOT_OPEN'],
    ["Les 10 km d'Allaire", 'Allaire', '56', 47.6383, -2.1631, '2027-03-07', 'ROAD', [10], [80], 'OPEN'],
    ['Trail de Brocéliande-Sud', 'Ploërmel', '56', 47.9317, -2.3958, '2027-10-03', 'TRAIL', [18, 35, 58], [420, 900, 1600], 'NOT_OPEN'],
    ['Semi de Pénestin', 'Pénestin', '56', 47.4817, -2.4769, '2027-09-05', 'ROAD', [10, 21.1], [55, 120], 'NOT_OPEN'],
    ['Trail des Moulins', 'Le Guerno', '56', 47.5806, -2.4061, '2027-11-07', 'TRAIL', [12, 22], [260, 470], 'NOT_OPEN'],
    ["Corrida de Noël d'Arradon", 'Arradon', '56', 47.6283, -2.8233, '2027-12-19', 'ROAD', [7], [60], 'NOT_OPEN'],
    ['Trail des Étangs de Hollande', 'Le Perray-en-Yvelines', '78', 48.6942, 1.8564, '2027-03-21', 'TRAIL', [13, 27], [180, 390], 'OPEN'],
    ['Trail des Bois de Meudon', 'Meudon', '92', 48.8125, 2.2369, '2027-02-14', 'TRAIL', [12, 24], [320, 650], 'OPEN'],
    ['10 km du Bois de Vincennes', 'Paris 12e', '75', 48.8283, 2.4333, '2027-04-18', 'ROAD', [10], [25], 'OPEN'],
    ['Trail de la Vallée de Chevreuse', 'Chevreuse', '78', 48.7067, 2.0381, '2027-05-02', 'TRAIL', [16, 32, 52], [450, 980, 1600], 'NOT_OPEN'],
    ['Semi de Boulogne-Billancourt', 'Boulogne-Billancourt', '92', 48.8353, 2.2408, '2027-11-21', 'ROAD', [10, 21.1], [30, 60], 'NOT_OPEN'],
    ['Cross de Saint-Cloud', 'Saint-Cloud', '92', 48.8453, 2.2181, '2027-01-31', 'CROSS', [5, 9], [70, 120], 'OPEN'],
    ['Trail des Rochers de Fontainebleau', 'Fontainebleau', '77', 48.4047, 2.7016, '2027-03-07', 'TRAIL', [15, 30, 60], [420, 900, 1800], 'FULL'],
    ['Foulées de Sèvres', 'Sèvres', '92', 48.8239, 2.2108, '2027-06-06', 'ROAD', [5, 10], [40, 80], 'NOT_OPEN'],
];

function eventsFor(id: string, kind: RaceKind, kms: number[], gains: number[]): RaceEventSummary[] {
    return kms.map((km, i) => ({
        id: `${id}-e${i}`,
        name: kind === 'ROAD' && km === 21.1 ? 'Semi' : kind === 'ROAD' && km === 42.2 ? 'Marathon' : `${String(km).replace('.', ',')} km`,
        kind: km >= 60 ? 'ULTRA' : kind,
        distanceMeters: Math.round(km * 1000),
        elevationGainMeters: gains[i] ?? null,
        priceEuros: Math.round(8 + km * 0.9),
        hasTrack: i !== kms.length - 1 || kms.length === 1 || kind !== 'ROAD',
    }));
}

const toSummary =
    (origin: { lat: number; lon: number }) =>
    (seed: Seed, i: number): RaceSummary => {
        const [name, city, dep, lat, lon, date, kind, kms, gains, reg] = seed;
        return {
            raceId: `race-${i}`,
            editionId: `ed-${i}-2027`,
            name,
            date,
            city,
            department: dep,
            lat,
            lon,
            distanceFromOriginMeters: Math.round(haversine(origin, { lat, lon })),
            registration: reg,
            events: eventsFor(`ed-${i}-2027`, kind, kms, gains),
            isPast: false,
            participated: false,
            targeted: i === 0,
        };
    };

const upcoming = SEEDS.map(toSummary(AMBON));

const past: RaceSummary[] = [
    {
        ...upcoming[2],
        editionId: 'ed-2-2026',
        date: '2026-02-22',
        isPast: true,
        participated: true,
        targeted: false,
        registration: 'CLOSED',
    },
    {
        ...upcoming[1],
        editionId: 'ed-1-2026',
        date: '2026-04-05',
        isPast: true,
        participated: false,
        targeted: false,
        registration: 'CLOSED',
    },
    {
        ...upcoming[12],
        editionId: 'ed-12-2026',
        date: '2026-02-07',
        isPast: true,
        participated: true,
        targeted: false,
        registration: 'CLOSED',
    },
];

export const RADIUS_KM = 40;

export const PARIS_RADIUS_KM = 30;
export const racesAroundParis = SEEDS.map(toSummary(PARIS))
    .filter((r) => r.distanceFromOriginMeters <= PARIS_RADIUS_KM * 1000)
    .sort((a, b) => a.date.localeCompare(b.date));

export const racesAroundAmbon = upcoming.filter((r) => r.distanceFromOriginMeters <= RADIUS_KM * 1000).sort((a, b) => a.date.localeCompare(b.date));

export const racesWithPast = [...past, ...racesAroundAmbon].sort((a, b) => a.date.localeCompare(b.date));

export const criteria: RaceSearchCriteria = {
    query: '',
    originLabel: 'Ambon (56)',
    radiusKm: RADIUS_KM,
    from: '2027-01-01',
    to: null,
    minDistanceKm: null,
    maxDistanceKm: null,
    maxElevationGain: null,
    kinds: [],
    openOnly: false,
    includePast: false,
};

export const parisCriteria: RaceSearchCriteria = {
    ...criteria,
    originLabel: 'Paris 15e',
    radiusKm: PARIS_RADIUS_KM,
};

export const trailCriteria: RaceSearchCriteria = {
    ...criteria,
    kinds: ['TRAIL'],
    minDistanceKm: 20,
    maxDistanceKm: 45,
};

// --- Detail: Trail de la Vilaine (Muzillac), ran in 2026 on the 28 km ---------

const vilaineStart = { lat: 47.5536, lon: -2.4806 };
const vilaine14 = makeTrack(vilaineStart.lat, vilaineStart.lon, 14, 310, 2);
const vilaine28 = makeTrack(vilaineStart.lat, vilaineStart.lon, 28, 640, 5);

const vilaineEvents = [
    {
        id: 'v14',
        name: '14 km',
        kind: 'TRAIL' as const,
        distanceMeters: 14000,
        elevationGainMeters: 310,
        priceEuros: 16,
        hasTrack: true,
        track: vilaine14,
        startTime: '10:00',
    },
    {
        id: 'v28',
        name: '28 km',
        kind: 'TRAIL' as const,
        distanceMeters: 28000,
        elevationGainMeters: 640,
        priceEuros: 24,
        hasTrack: true,
        track: vilaine28,
        startTime: '09:00',
    },
];

const vilaineEditions: EditionSummary[] = [
    {
        editionId: 'ed-2-2027',
        year: 2027,
        date: '2027-02-21',
        isPast: false,
        participation: null,
    },
    {
        editionId: 'ed-2-2026',
        year: 2026,
        date: '2026-02-22',
        isPast: true,
        participation: {
            activityId: 'act-vilaine-26',
            eventName: '28 km',
            movingSeconds: 2 * 3600 + 41 * 60 + 12,
            distanceMeters: 28336,
            track: myRunTrack(vilaine28),
        },
    },
    {
        editionId: 'ed-2-2025',
        year: 2025,
        date: '2025-02-23',
        isPast: true,
        participation: null,
    },
    {
        editionId: 'ed-2-2024',
        year: 2024,
        date: '2024-02-25',
        isPast: true,
        participation: null,
    },
];

const sources = [
    {
        name: 'Calendrier FFA',
        url: 'https://www.athle.fr',
        readAt: '2026-12-26T03:12:00',
    },
    {
        name: 'Page organisateur',
        url: 'https://example.org/trail-de-la-vilaine',
        readAt: '2026-12-26T03:14:00',
    },
    {
        name: 'Tracedetrail (GPX 28 km)',
        url: 'https://tracedetrail.fr',
        readAt: '2026-12-20T03:20:00',
    },
];

export const raceUpcoming: RaceDetail = {
    raceId: 'race-2',
    editionId: 'ed-2-2027',
    name: 'Trail de la Vilaine',
    date: '2027-02-21',
    city: 'Muzillac',
    department: '56',
    lat: 47.5536,
    lon: -2.4806,
    officialUrl: 'https://example.org/trail-de-la-vilaine',
    registrationUrl: 'https://example.org/inscription',
    registration: 'OPEN',
    registrationOpensAt: null,
    isPast: false,
    targeted: false,
    programId: null,
    events: vilaineEvents,
    editions: vilaineEditions,
    sources,
    lockedFields: [],
};

export const raceTargeted: RaceDetail = { ...raceUpcoming, targeted: true, programId: 'prog-1' };

/** The 2026 edition, which the athlete ran: their GPX shows over the official track. */
export const racePastRan: RaceDetail = {
    ...raceUpcoming,
    editionId: 'ed-2-2026',
    date: '2026-02-22',
    registration: 'CLOSED',
    isPast: true,
    lockedFields: ['D+ du 28 km'],
};

export const racePastNotRan: RaceDetail = {
    ...racePastRan,
    editionId: 'ed-2-2025',
    date: '2025-02-23',
};

export const raceNoTrack: RaceDetail = {
    ...raceUpcoming,
    events: raceUpcoming.events.map((e) => (e.id === 'v28' ? { ...e, hasTrack: false, track: [] } : e)),
};

// --- Sources -------------------------------------------------------------------

export const sourceStatuses: SourceStatus[] = [
    {
        key: 'ffa',
        name: 'Calendrier FFA',
        description: 'Courses labellisées · athle.fr',
        enabled: true,
        state: 'OK',
        lastRunAt: '2026-12-26T03:12:00',
        lastRunSeconds: 540,
        added: 12,
        updated: 87,
        errors: 0,
        racesTotal: 2140,
    },
    {
        key: 'platform-a',
        name: "Plateforme d'inscription A",
        description: 'Listes publiques · à choisir après relevé',
        enabled: true,
        state: 'OK',
        lastRunAt: '2026-12-26T03:21:00',
        lastRunSeconds: 380,
        added: 5,
        updated: 41,
        errors: 0,
        racesTotal: 860,
    },
    {
        key: 'platform-b',
        name: "Plateforme d'inscription B",
        description: 'Listes publiques · à choisir après relevé',
        enabled: true,
        state: 'WARNING',
        lastRunAt: '2026-12-26T03:28:00',
        lastRunSeconds: 610,
        added: 2,
        updated: 19,
        errors: 3,
        racesTotal: 512,
    },
    {
        key: 'organizer',
        name: 'Pages organisateurs (IA)',
        description: 'Relit les sites officiels connus · Gemini',
        enabled: true,
        state: 'OK',
        lastRunAt: '2026-12-26T03:46:00',
        lastRunSeconds: 1020,
        added: 0,
        updated: 64,
        errors: 1,
        racesTotal: 1310,
    },
    {
        key: 'gpx',
        name: 'Tracés GPX',
        description: 'Tracedetrail, OpenRunner · par nom + date',
        enabled: true,
        state: 'ERROR',
        lastRunAt: '2026-12-26T03:58:00',
        lastRunSeconds: 300,
        added: 0,
        updated: 0,
        errors: 14,
        racesTotal: 980,
    },
    {
        key: 'datatourisme',
        name: 'DATAtourisme',
        description: 'Open data · compléments (V2)',
        enabled: false,
        state: 'NEVER',
        lastRunAt: null,
        lastRunSeconds: null,
        added: 0,
        updated: 0,
        errors: 0,
        racesTotal: 0,
    },
];

export const syncRuns: SyncRunRow[] = [
    {
        id: 'r1',
        startedAt: '2026-12-26T03:00:00',
        trigger: 'NIGHTLY',
        durationSeconds: 3480,
        added: 19,
        updated: 211,
        merged: 7,
        errors: 18,
        state: 'WARNING',
    },
    {
        id: 'r2',
        startedAt: '2026-12-25T14:32:00',
        trigger: 'MANUAL',
        durationSeconds: 3120,
        added: 4,
        updated: 96,
        merged: 2,
        errors: 0,
        state: 'OK',
    },
    {
        id: 'r3',
        startedAt: '2026-12-25T03:00:00',
        trigger: 'NIGHTLY',
        durationSeconds: 3390,
        added: 11,
        updated: 188,
        merged: 5,
        errors: 0,
        state: 'OK',
    },
    {
        id: 'r4',
        startedAt: '2026-12-24T03:00:00',
        trigger: 'NIGHTLY',
        durationSeconds: 3610,
        added: 23,
        updated: 240,
        merged: 9,
        errors: 2,
        state: 'WARNING',
    },
    {
        id: 'r5',
        startedAt: '2026-12-23T03:00:00',
        trigger: 'NIGHTLY',
        durationSeconds: 3302,
        added: 8,
        updated: 175,
        merged: 3,
        errors: 0,
        state: 'OK',
    },
    {
        id: 'r6',
        startedAt: '2026-12-22T03:00:00',
        trigger: 'NIGHTLY',
        durationSeconds: 3290,
        added: 15,
        updated: 201,
        merged: 6,
        errors: 0,
        state: 'OK',
    },
];

// --- Add by URL ----------------------------------------------------------------

export const extracted: ExtractedRace = {
    url: 'https://example.org/trail-des-chaos',
    name: 'Trail des Chaos',
    date: '2027-05-30',
    city: 'Huelgoat',
    department: '29',
    events: [
        {
            id: 'x1',
            name: '15 km',
            kind: 'TRAIL',
            distanceMeters: 15000,
            elevationGainMeters: 420,
            priceEuros: 15,
            hasTrack: true,
        },
        {
            id: 'x2',
            name: '32 km',
            kind: 'TRAIL',
            distanceMeters: 32000,
            elevationGainMeters: 980,
            priceEuros: 28,
            hasTrack: true,
        },
    ],
    trackFound: true,
    confidence: 'HIGH',
    duplicateOf: null,
};

export const extractedDuplicate: ExtractedRace = {
    ...extracted,
    confidence: 'MEDIUM',
    trackFound: false,
    duplicateOf: { name: 'Trail des Chaos de Huelgoat', date: '2027-05-30' },
};
