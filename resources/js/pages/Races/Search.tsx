import { Head, router } from '@inertiajs/react';
import type { RaceAlert } from '@/features/trailfinder/components/RaceAlerts';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { AppLayout } from '@/layouts/AppLayout';
import { RaceFiltersSheet, type Place } from '@/features/trailfinder/components/RaceFiltersSheet';
import { chipsOf, clearChip, toQuery, withoutFilters } from '@/features/trailfinder/domain/criteria';
import type { RaceSearchCriteria, RaceSummary } from '@/features/trailfinder/domain/types';
import { AddByUrlDialog } from '@/features/trailfinder/views/AddByUrlDialog';
import type { ExtractedRace } from '@/features/trailfinder/domain/types';
import { RaceSearchView } from '@/features/trailfinder/views/RaceSearchView';

interface Props {
    criteria: RaceSearchCriteria;
    origin: { lat: number; lon: number } | null;
    races: RaceSummary[];
    today: string;
    /** Catalogue admin: may add a race by its link. */
    canAdd: boolean;
    alerts: RaceAlert[];
    syncTroubles: { name: string; level: 'WARNING' | 'FAILING'; problem: string }[];
}

function xsrfToken(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

/** The last search, so "Courses" reopens where the athlete left it. */
export const LAST_SEARCH_KEY = 'trailfinder:last-search';
const FRANCE = { lat: 46.6, lon: 2.4 };

function search(c: RaceSearchCriteria, origin: { lat: number; lon: number } | null) {
    const query = toQuery(c, origin);
    if (origin) localStorage.setItem(LAST_SEARCH_KEY, JSON.stringify(query));
    router.get('/races', query, { preserveState: true, preserveScroll: true, replace: true });
}

/** Container of "Courses": the URL holds the search, the backend answers it. */
export default function RaceSearch({ criteria, origin, races, canAdd, alerts, syncTroubles }: Props) {
    const [adding, setAdding] = useState<{ url: string; state: 'idle' | 'analysing' | 'done' | 'failed'; result: ExtractedRace | null; error?: string } | null>(
        null,
    );
    const [submitting, setSubmitting] = useState(false);
    const analyse = async (url: string) => {
        setAdding({ url, state: 'analysing', result: null });
        try {
            const res = await fetch('/races/link/analyse', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
                body: JSON.stringify({ url }),
            });
            const body = (await res.json()) as { race?: ExtractedRace; message?: string };
            setAdding({ url, state: res.ok && body.race ? 'done' : 'failed', result: body.race ?? null, error: body.message });
        } catch {
            setAdding({ url, state: 'failed', result: null, error: 'La page ne répond pas.' });
        }
    };
    const [c, setC] = useState(criteria);
    const [where, setWhere] = useState(origin);
    const [mode, setMode] = useState<'list' | 'map'>('list');
    const [filtersOpen, setFiltersOpen] = useState(false);
    // The filters as they were when the sheet opened: "Annuler" puts them back.
    const before = useRef<{ c: RaceSearchCriteria; where: { lat: number; lon: number } | null }>({ c: criteria, where: origin });
    const openFilters = () => {
        before.current = { c, where };
        setFiltersOpen(true);
    };
    const [selected, setSelected] = useState<string | null>(null);
    const [places, setPlaces] = useState<Place[]>([]);
    const typing = useRef<number | undefined>(undefined);

    // No place in the URL: reopen the last search, or ask where.
    useEffect(() => {
        if (origin) return;
        const last = localStorage.getItem(LAST_SEARCH_KEY);
        if (last) router.get('/races', JSON.parse(last) as Record<string, string>, { replace: true });
        else setFiltersOpen(true);
    }, [origin]);

    useEffect(() => setC(criteria), [criteria]);

    const debounce = (fn: () => void) => {
        window.clearTimeout(typing.current);
        typing.current = window.setTimeout(fn, 350);
    };

    const typePlace = (label: string) => {
        setC((x) => ({ ...x, originLabel: label }));
        debounce(async () => {
            if (label.trim().length < 3) return setPlaces([]);
            const res = await fetch(`/races/places?q=${encodeURIComponent(label)}`, { headers: { Accept: 'application/json' } });
            setPlaces(res.ok ? ((await res.json()) as { places: Place[] }).places : []);
        });
    };

    const locate =
        typeof navigator !== 'undefined' && 'geolocation' in navigator
            ? () =>
                  navigator.geolocation.getCurrentPosition((pos) => {
                      setWhere({ lat: pos.coords.latitude, lon: pos.coords.longitude });
                      setC((x) => ({ ...x, originLabel: 'Ma position' }));
                      setPlaces([]);
                  })
            : undefined;

    return (
        <>
            <Head title="Courses" />
            <RaceSearchView
                criteria={{ ...c, originLabel: c.originLabel || 'Choisir un lieu' }}
                origin={where ?? FRANCE}
                races={races}
                chips={chipsOf(c)}
                mode={mode}
                selectedId={selected}
                onQueryChange={(query) => {
                    const next = { ...c, query };
                    setC(next);
                    debounce(() => search(next, where));
                }}
                onOpenFilters={openFilters}
                onRemoveChip={(key) => search(clearChip(c, key), where)}
                onMode={setMode}
                onSelect={setSelected}
                onOpen={(editionId) => router.visit(`/races/${editionId}`)}
                onOpenSources={() => router.visit('/races/sources')}
                alerts={alerts}
                syncTroubles={syncTroubles}
                onOpenAlert={(a) => router.post(`/races/alerts/${a.id}/read`, {}, { onSuccess: () => router.visit(`/races/${a.raceId}/${a.date}`) })}
                onDismissAlert={(a) => router.post(`/races/alerts/${a.id}/read`, {}, { preserveScroll: true, preserveState: true })}
                onAddByUrl={canAdd ? () => setAdding({ url: '', state: 'idle', result: null }) : undefined}
            />
            <AddByUrlDialog
                open={adding !== null}
                url={adding?.url ?? ''}
                state={adding?.state ?? 'idle'}
                result={adding?.result ?? null}
                error={adding?.error}
                adding={submitting}
                onUrlChange={(url) => setAdding({ url, state: 'idle', result: null })}
                onAnalyse={() => adding && analyse(adding.url.trim())}
                onClose={() => setAdding(null)}
                onSubmit={() => {
                    setSubmitting(true);
                    router.post('/races/link', {}, { onFinish: () => setSubmitting(false) });
                }}
            />
            <RaceFiltersSheet
                open={filtersOpen}
                criteria={c}
                resultCount={races.length}
                applyLabel={where ? 'Voir les courses' : 'Choisis un lieu'}
                places={places}
                onPickPlace={(p) => {
                    setWhere({ lat: p.latitude, lon: p.longitude });
                    setC((x) => ({ ...x, originLabel: p.label }));
                    setPlaces([]);
                }}
                onLocate={locate}
                onChange={(patch) => (patch.originLabel !== undefined ? typePlace(patch.originLabel) : setC((x) => ({ ...x, ...patch })))}
                onClear={() => setC(withoutFilters)}
                onClose={() => {
                    setFiltersOpen(false);
                    setPlaces([]);
                    if (where) search(c, where);
                }}
                onCancel={() => {
                    setFiltersOpen(false);
                    setPlaces([]);
                    setC(before.current.c);
                    setWhere(before.current.where);
                }}
            />
        </>
    );
}

RaceSearch.layout = (page: ReactNode) => <AppLayout fullBleed>{page}</AppLayout>;
