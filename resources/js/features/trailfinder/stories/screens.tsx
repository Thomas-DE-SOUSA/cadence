/**
 * Storybook-only screens: the pure views wired to local state and fixtures, so
 * the mock-ups can be clicked through on the phone (search → race → sheets).
 * The real wiring will be the Inertia containers.
 */
import { useMemo, useState } from 'react';
import { RaceFiltersSheet } from '../components/RaceFiltersSheet';
import { chipsOf, clearChip } from '../domain/criteria';
import { correctionValuesOf, withCorrection } from '../domain/correction';
import type { RaceDetail, RaceSearchCriteria, RaceSummary } from '../domain/types';
import { AddByUrlDialog } from '../views/AddByUrlDialog';
import { CorrectRaceDialog } from '../views/CorrectRaceDialog';
import { MakeObjectiveDialog } from '../views/MakeObjectiveDialog';
import { ParticipationDialog } from '../views/ParticipationDialog';
import { RaceDetailView } from '../views/RaceDetailView';
import { RaceSearchView } from '../views/RaceSearchView';
import { RaceSourcesView } from '../views/RaceSourcesView';
import { extracted, NOW, racePastRan, raceUpcoming, sourceStatuses, syncRuns } from './fixtures';

/** Client-side stand-in for the backend search. */
export function applyCriteria(all: RaceSummary[], c: RaceSearchCriteria): RaceSummary[] {
    const q = c.query.trim().toLowerCase();
    return all.filter((r) => {
        if (!c.includePast && r.isPast) return false;
        if (r.distanceFromOriginMeters > c.radiusKm * 1000) return false;
        if (q && !`${r.name} ${r.city}`.toLowerCase().includes(q)) return false;
        if (c.openOnly && r.registration !== 'OPEN') return false;
        if (c.from && r.date < c.from && !r.isPast) return false;
        if (c.to && r.date > c.to) return false;
        return r.events.some(
            (e) =>
                (c.kinds.length === 0 || c.kinds.includes(e.kind)) &&
                (c.minDistanceKm === null || e.distanceMeters >= c.minDistanceKm * 1000) &&
                (c.maxDistanceKm === null || e.distanceMeters <= c.maxDistanceKm * 1000) &&
                (c.maxElevationGain === null || (e.elevationGainMeters ?? 0) <= c.maxElevationGain),
        );
    });
}

export function SearchScreen({
    initial,
    all,
    origin,
    initialMode = 'list',
    initialFiltersOpen = false,
    initialSelectedId = null,
    onOpen,
    onOpenSources,
}: {
    initial: RaceSearchCriteria;
    all: RaceSummary[];
    origin: { lat: number; lon: number };
    initialMode?: 'list' | 'map';
    initialFiltersOpen?: boolean;
    initialSelectedId?: string | null;
    onOpen?: (race: RaceSummary) => void;
    onOpenSources?: () => void;
}) {
    const [c, setC] = useState(initial);
    const [mode, setMode] = useState(initialMode);
    const [filters, setFilters] = useState(initialFiltersOpen);
    const [addOpen, setAddOpen] = useState(false);
    const [selected, setSelected] = useState<string | null>(initialSelectedId);
    const races = useMemo(() => applyCriteria(all, c), [all, c]);
    return (
        <>
            <RaceSearchView
                criteria={c}
                origin={origin}
                races={races}
                chips={chipsOf(c)}
                mode={mode}
                selectedId={selected}
                onQueryChange={(query) => setC((x) => ({ ...x, query }))}
                onOpenFilters={() => setFilters(true)}
                onRemoveChip={(k) => setC((x) => clearChip(x, k))}
                onMode={setMode}
                onSelect={setSelected}
                onOpen={(id) => {
                    const race = races.find((r) => r.editionId === id);
                    if (race) onOpen?.(race);
                }}
                onAddByUrl={() => setAddOpen(true)}
                onOpenSources={onOpenSources}
            />
            <RaceFiltersSheet
                open={filters}
                criteria={c}
                resultCount={races.length}
                onChange={(p) => setC((x) => ({ ...x, ...p }))}
                onClear={() =>
                    setC({
                        ...initial,
                        from: null,
                        to: null,
                        kinds: [],
                        minDistanceKm: null,
                        maxDistanceKm: null,
                        maxElevationGain: null,
                        openOnly: false,
                        includePast: false,
                    })
                }
                onClose={() => setFilters(false)}
            />
            <AddByUrlDialog
                open={addOpen}
                url={extracted.url}
                state="done"
                result={extracted}
                onClose={() => setAddOpen(false)}
                onSubmit={() => setAddOpen(false)}
            />
        </>
    );
}

export function DetailScreen({
    race,
    eventId,
    initialSheet = null,
    onBack,
}: {
    race: RaceDetail;
    eventId?: string;
    initialSheet?: 'objective' | 'participation' | 'correct' | null;
    onBack?: () => void;
}) {
    const [event, setEvent] = useState(eventId ?? race.events[race.events.length - 1].id);
    const [sheet, setSheet] = useState(initialSheet);
    const [priority, setPriority] = useState<'A' | 'B' | 'C'>('A');
    const [goal, setGoal] = useState('');
    const [activity, setActivity] = useState<string | null>(null);
    const [correction, setCorrection] = useState(() => correctionValuesOf(race));
    const close = () => setSheet(null);
    return (
        <>
            <RaceDetailView
                race={race}
                today={NOW}
                selectedEventId={event}
                onBack={onBack}
                onSelectEvent={setEvent}
                onTarget={() => setSheet('objective')}
                onParticipate={() => setSheet('participation')}
                onCorrect={() => setSheet('correct')}
            />
            <MakeObjectiveDialog
                open={sheet === 'objective'}
                raceName={race.name}
                raceDate={race.date}
                events={race.events}
                eventId={event}
                priority={priority}
                goalTime={goal}
                startDate="2026-12-28"
                weeks={8}
                onChange={(p) => {
                    if (p.eventId) setEvent(p.eventId);
                    if (p.priority) setPriority(p.priority);
                    if (p.goalTime !== undefined) setGoal(p.goalTime);
                }}
                onClose={close}
                onSubmit={close}
            />
            <ParticipationDialog
                open={sheet === 'participation'}
                raceName={race.name}
                year={new Date(race.date).getFullYear()}
                events={race.events}
                eventId={event}
                candidates={[{ activityId: 'a1', date: race.date, distanceMeters: 28290, movingSeconds: 9672 }]}
                selectedActivityId={activity}
                preview={null}
                onChange={(p) => {
                    if (p.eventId) setEvent(p.eventId);
                    if (p.selectedActivityId !== undefined) setActivity(p.selectedActivityId);
                }}
                onClose={close}
                onSubmit={close}
            />
            <CorrectRaceDialog
                open={sheet === 'correct'}
                values={correction}
                lockedFields={race.lockedFields}
                onChange={(f, v) => setCorrection((c) => withCorrection(c, f, v))}
                onAddEvent={() =>
                    setCorrection((c) => ({ ...c, events: [...c.events, { key: `new-${c.events.length}`, name: '', distanceKm: '', elevationGain: '' }] }))
                }
                onRemoveEvent={(k) => setCorrection((c) => ({ ...c, events: c.events.filter((e) => e.key !== k) }))}
                onClose={close}
                onSubmit={close}
            />
        </>
    );
}

export function SourcesScreen({ syncing = false, onBack }: { syncing?: boolean; onBack?: () => void }) {
    const [running, setRunning] = useState(syncing);
    return (
        <RaceSourcesView
            now={NOW}
            sources={running ? sourceStatuses.map((s, i) => (i < 2 ? { ...s, state: 'RUNNING' as const } : s)) : sourceStatuses}
            runs={syncRuns}
            zones={['Île-de-France', 'Bretagne']}
            stats={{ races: 3870, upcoming: 2412, withTrack: 2630 }}
            nextRunLabel="Cette nuit, 3 h"
            syncing={running}
            onBack={onBack}
            onSyncNow={() => setRunning(true)}
        />
    );
}

/** The whole flow, as on the phone: search → race page → back, and the sources screen. */
export function TrailfinderApp(props: { initial: RaceSearchCriteria; all: RaceSummary[]; origin: { lat: number; lon: number } }) {
    const [screen, setScreen] = useState<{ name: 'search' } | { name: 'detail'; race: RaceDetail } | { name: 'sources' }>({ name: 'search' });
    if (screen.name === 'detail') return <DetailScreen race={screen.race} onBack={() => setScreen({ name: 'search' })} />;
    if (screen.name === 'sources') return <SourcesScreen onBack={() => setScreen({ name: 'search' })} />;
    return (
        <SearchScreen
            {...props}
            onOpen={(r) =>
                setScreen({
                    name: 'detail',
                    race: r.isPast
                        ? racePastRan
                        : {
                              ...raceUpcoming,
                              name: r.name,
                              city: r.city,
                              department: r.department,
                              date: r.date,
                              registration: r.registration,
                              targeted: r.targeted,
                          },
                })
            }
            onOpenSources={() => setScreen({ name: 'sources' })}
        />
    );
}
