import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { type PrepRace, PrepRacesView } from './PrepRacesView';

/** Same key as the "Courses" search: the last place the athlete searched around. */
const LAST_SEARCH_KEY = 'trailfinder:last-search';

function lastPlace(): { lat: string; lon: string; place: string } | null {
    try {
        const q = JSON.parse(localStorage.getItem(LAST_SEARCH_KEY) ?? 'null') as Record<string, string> | null;
        return q && q.lat && q.lon ? { lat: q.lat, lon: q.lon, place: q.place || 'ton lieu de recherche' } : null;
    } catch {
        return null;
    }
}

/** Container: asks the catalogue for tune-up races before the goal race. */
export function PrepRaces({ date, meters, trail }: { date: string; meters: number; trail: boolean }) {
    const [where] = useState(lastPlace);
    const [races, setRaces] = useState<PrepRace[]>([]);
    const [loading, setLoading] = useState(where !== null);

    useEffect(() => {
        if (!where) return;
        const q = new URLSearchParams({ date, meters: String(meters), trail: trail ? '1' : '0', lat: where.lat, lon: where.lon });
        fetch(`/races/prep?${q}`, { headers: { Accept: 'application/json' } })
            .then((r) => (r.ok ? r.json() : { races: [] }))
            .then((d: { races: PrepRace[] }) => setRaces(d.races))
            .catch(() => setRaces([]))
            .finally(() => setLoading(false));
    }, [date, meters, trail, where]);

    return (
        <PrepRacesView
            races={races}
            place={where?.place ?? null}
            loading={loading}
            onOpen={(r) => router.visit(`/races/${r.raceId}/${r.date}`)}
            onChoosePlace={() => router.visit('/races')}
        />
    );
}
