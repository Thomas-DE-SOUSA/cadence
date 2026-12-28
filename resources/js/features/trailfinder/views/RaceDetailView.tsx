import {
    ArrowLeft,
    Bell,
    BellRing,
    CalendarDays,
    CalendarRange,
    ExternalLink,
    FileUp,
    Flag,
    Link2,
    MapPin,
    Pencil,
    Target,
    Ticket,
    Trash2,
} from 'lucide-react';
import { RaceKindBadge, RegistrationBadge, TargetedBadge } from '../components/Badges';
import { PastRunsNote } from '../components/PastRunsNote';
import { ElevationProfile } from '../components/ElevationProfile';
import { MyRunPanel } from '../components/MyRunPanel';
import { RaceEventPicker } from '../components/RaceEventPicker';
import { type RaceWeatherInfo, RaceWeatherBlock } from '../components/RaceWeatherBlock';
import { SourcesList } from '../components/SourcesList';
import { PlaceMap } from '../components/PlaceMap';
import { TrackMap } from '../components/TrackMap';
import { formatCountdown, formatKm, formatRaceDate } from '../domain/format';
import type { RaceDetail } from '../domain/types';

export interface RaceDetailViewProps {
    /** Race-day weather, loaded after the page. */
    weather?: RaceWeatherInfo | null;
    race: RaceDetail;
    today: string;
    selectedEventId: string;
    onBack?: () => void;
    onSelectEvent?: (eventId: string) => void;
    onTarget?: () => void;
    /** The race is already my objective: open its training program (Programme tab). */
    onOpenProgram?: () => void;
    onOpenRacePlan?: () => void;
    /** "Suivre": alerts when registration opens or closes, and three weeks before. Upcoming races only. */
    onToggleFollow?: () => void;
    onParticipate?: (editionId: string) => void;
    onCorrect?: () => void;
    onOpenEdition?: (editionId: string) => void;
    /** "Ajouter le tracé GPX" of the selected event — absent when the athlete cannot edit the catalogue. */
    onAddTrack?: (eventId: string) => void;
    /** A GPX is being sent. */
    addingTrack?: boolean;
    /** Catalogue admin: removes the official track of an event. */
    onRemoveTrack?: (eventId: string) => void;
    /** Catalogue admin: fetches the event's GPX from a link. */
    onTrackFromLink?: (eventId: string) => void;
    /** "retirer" my run from this edition. */
    onRemoveParticipation?: () => void;
}

const FLOAT = 'absolute top-3 z-10 flex h-10 w-10 items-center justify-center rounded-full bg-white text-neutral-800 shadow-md';

/**
 * Race page (layout C, chosen 2026-12-26 — "carte plein écran", Komoot-like): the track fills the screen,
 * the race sits in a panel over its lower half; the panel scrolls for the rest.
 */
export function RaceDetailView(p: RaceDetailViewProps) {
    const r = p.race;
    const event = r.events.find((e) => e.id === p.selectedEventId) ?? r.events[0] ?? null;
    const myRun = r.editions.find((e) => e.editionId === r.editionId)?.participation ?? null;
    // My GPX goes on the map next to the official course of my event — or alone when there is no official course.
    const myRunOnEvent = myRun && (!event || myRun.eventName === event.name || !event.hasTrack) ? myRun : null;
    const officialLine = event?.hasTrack ? [{ points: event.track, color: '#1c855a' }] : [];
    const mainAction = r.isPast ? (myRun || !p.onParticipate ? null : 'participate') : r.targeted ? 'program' : 'target';
    const canRegister = !r.isPast && r.registration === 'OPEN' && r.registrationUrl !== null;

    return (
        <div className="relative h-full overflow-hidden bg-neutral-100">
            {!event?.hasTrack && !myRunOnEvent?.track.length && <PlaceMap lat={r.lat} lon={r.lon} className="absolute inset-x-0 top-0 h-[52%]" />}
            {(event?.hasTrack || !!myRunOnEvent?.track.length) && (
                <TrackMap
                    lines={[...officialLine, ...(myRunOnEvent ? [{ points: myRunOnEvent.track, color: '#f97316', dashed: officialLine.length > 0 }] : [])]}
                    className="absolute inset-x-0 top-0 h-[52%]"
                    zoomControl={false}
                />
            )}
            {myRunOnEvent && officialLine.length > 0 && (
                <div className="absolute left-3 top-[calc(46%-40px)] z-10 flex gap-3 rounded-lg bg-white/95 px-2.5 py-1 text-[11px] font-semibold text-neutral-600 shadow">
                    <span className="inline-flex items-center gap-1">
                        <span className="h-0.5 w-3 bg-brand-500" /> Parcours officiel
                    </span>
                    <span className="inline-flex items-center gap-1">
                        <span className="h-0.5 w-3 bg-orange-500" /> Mon GPX
                    </span>
                </div>
            )}
            <button onClick={p.onBack} className={`${FLOAT} left-3`} aria-label="Retour aux courses">
                <ArrowLeft size={19} />
            </button>
            <div className="absolute right-3 top-3 z-10 flex gap-2">
                {p.onCorrect && (
                    <button
                        onClick={p.onCorrect}
                        className="flex h-10 w-10 items-center justify-center rounded-full bg-white text-neutral-800 shadow-md"
                        aria-label="Corriger la fiche"
                    >
                        <Pencil size={16} />
                    </button>
                )}
                {r.officialUrl && (
                    <a
                        href={r.officialUrl}
                        target="_blank"
                        rel="noreferrer"
                        className="flex h-10 w-10 items-center justify-center rounded-full bg-white text-neutral-800 shadow-md"
                        aria-label="Site officiel"
                    >
                        <ExternalLink size={16} />
                    </a>
                )}
            </div>

            <div className="absolute inset-x-0 bottom-0 top-[46%] z-20 flex flex-col rounded-t-3xl bg-white shadow-[0_-8px_30px_rgba(0,0,0,0.12)]">
                <div className="shrink-0 space-y-3 border-b border-neutral-100 px-4 pb-3">
                    <div className="mx-auto mt-2 h-1.5 w-10 rounded-full bg-neutral-200" />
                    <div className="space-y-1.5">
                        <div className="flex flex-wrap items-center gap-1.5">
                            <span
                                className={`rounded-md px-2 py-0.5 text-xs font-bold ${r.isPast ? 'border border-neutral-200 bg-white text-neutral-600' : 'bg-neutral-900 text-white'}`}
                            >
                                {formatCountdown(r.date, p.today)}
                            </span>
                            {event && <RaceKindBadge kind={event.kind} />}
                            {r.targeted && <TargetedBadge />}
                            {!r.isPast && <RegistrationBadge status={r.registration} compact />}
                        </div>
                        <h1 className="text-[22px] font-extrabold leading-tight tracking-tight">{r.name}</h1>
                        <p className="flex flex-wrap gap-x-3 text-sm text-neutral-500">
                            <span className="inline-flex items-center gap-1">
                                <CalendarDays size={13} /> {formatRaceDate(r.date)}
                            </span>
                            <span className="inline-flex items-center gap-1">
                                <MapPin size={13} /> {r.city}
                            </span>
                        </p>
                    </div>
                </div>

                <div className="min-h-0 flex-1 space-y-6 overflow-y-auto px-4 pb-6 pt-4">
                    {(mainAction || canRegister) && (
                        <div className="flex gap-2">
                            {mainAction === 'participate' && (
                                <button
                                    onClick={() => p.onParticipate?.(r.editionId)}
                                    className="flex h-12 flex-1 items-center justify-center gap-2 rounded-xl bg-amber-500 text-base font-bold text-white"
                                >
                                    <Flag size={18} /> J'y ai participé
                                </button>
                            )}
                            {mainAction === 'program' && (
                                <button
                                    onClick={p.onOpenProgram}
                                    className="flex h-12 flex-1 items-center justify-center gap-2 rounded-xl bg-neutral-900 text-base font-bold text-white"
                                >
                                    <CalendarRange size={18} /> Voir mon programme
                                </button>
                            )}
                            {mainAction === 'program' && p.onOpenRacePlan && (
                                <button
                                    onClick={p.onOpenRacePlan}
                                    className="flex h-12 flex-1 cursor-pointer items-center justify-center gap-2 rounded-xl bg-brand-500 text-base font-bold text-white"
                                >
                                    <Flag size={18} /> Plan de course
                                </button>
                            )}
                            {mainAction === 'target' && (
                                <button
                                    onClick={p.onTarget}
                                    className="flex h-12 flex-1 items-center justify-center gap-2 rounded-xl bg-brand-500 text-base font-bold text-white"
                                >
                                    <Target size={18} /> Mon objectif
                                </button>
                            )}
                            {p.onToggleFollow && !r.isPast && (
                                <button
                                    onClick={p.onToggleFollow}
                                    aria-pressed={r.followed === true}
                                    aria-label={r.followed ? 'Ne plus suivre' : 'Suivre'}
                                    title={r.followed ? 'Ne plus suivre cette course' : "Suivre : alerte à l'ouverture des inscriptions et 3 semaines avant"}
                                    className={`flex h-12 w-12 shrink-0 cursor-pointer items-center justify-center rounded-xl border ${r.followed ? 'border-brand-500 bg-brand-50 text-brand-600' : 'border-neutral-200 text-neutral-600'}`}
                                >
                                    {r.followed ? <BellRing size={18} /> : <Bell size={18} />}
                                </button>
                            )}
                            {canRegister && (
                                <a
                                    href={r.registrationUrl ?? r.officialUrl ?? undefined}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="flex h-12 items-center justify-center gap-1.5 rounded-xl border border-neutral-200 px-4 text-[15px] font-semibold text-neutral-700"
                                >
                                    <Ticket size={17} /> S'inscrire
                                </a>
                            )}
                        </div>
                    )}
                    {myRun && (
                        <MyRunPanel
                            run={myRun}
                            officialTrack={r.events.find((e) => e.name === myRun.eventName)?.track ?? []}
                            onRemove={p.onRemoveParticipation}
                        />
                    )}
                    <PastRunsNote editions={r.editions} currentEditionId={r.editionId} onOpen={p.onOpenEdition} />
                    <section className="space-y-3">
                        <h2 className="text-sm font-bold text-neutral-800">Parcours officiel</h2>
                        {event ? (
                            <>
                                <RaceEventPicker events={r.events} selected={event} onSelect={p.onSelectEvent} />
                                {event.hasTrack && <ElevationProfile track={event.track} height={120} />}
                                {event.hasTrack && event.trackSource && (
                                    <p className="text-right text-[11px] text-neutral-500">
                                        Tracé :{' '}
                                        {event.trackSource.url ? (
                                            <a href={event.trackSource.url} target="_blank" rel="noreferrer" className="underline">
                                                {event.trackSource.name}
                                            </a>
                                        ) : (
                                            event.trackSource.name
                                        )}
                                    </p>
                                )}
                                {event.hasTrack &&
                                    event.trackDistanceMeters &&
                                    Math.abs(event.trackDistanceMeters - event.distanceMeters) > event.distanceMeters * 0.1 && (
                                        <p className="text-xs text-amber-700">
                                            Le GPX fait {formatKm(event.trackDistanceMeters)} pour une épreuve annoncée à {formatKm(event.distanceMeters)}.
                                        </p>
                                    )}
                                {p.onAddTrack && (
                                    <button
                                        onClick={() => p.onAddTrack?.(event.id)}
                                        disabled={p.addingTrack}
                                        className="flex h-11 w-full items-center justify-center gap-2 rounded-xl border border-dashed border-neutral-300 text-sm font-semibold text-neutral-600 disabled:opacity-60"
                                    >
                                        <FileUp size={16} />
                                        {p.addingTrack ? 'Envoi du tracé…' : event.hasTrack ? 'Remplacer le tracé GPX' : 'Ajouter le tracé GPX'}
                                    </button>
                                )}
                                {p.onTrackFromLink && (
                                    <button
                                        onClick={() => p.onTrackFromLink?.(event.id)}
                                        disabled={p.addingTrack}
                                        className="mx-auto flex items-center gap-1.5 px-2 py-1 text-xs font-medium text-neutral-500 hover:text-neutral-800"
                                    >
                                        <Link2 size={13} /> Tracé depuis un lien
                                    </button>
                                )}
                                {p.onRemoveTrack && event.hasTrack && (
                                    <button
                                        onClick={() => p.onRemoveTrack?.(event.id)}
                                        className="mx-auto flex items-center gap-1.5 px-2 py-1 text-xs font-medium text-neutral-500 hover:text-rose-600"
                                    >
                                        <Trash2 size={13} /> Supprimer le tracé
                                    </button>
                                )}
                            </>
                        ) : (
                            <p className="rounded-xl bg-neutral-50 px-3 py-2.5 text-sm text-neutral-500">
                                Distances pas encore connues : la synchro les complétera dès qu'une source les donne.
                            </p>
                        )}
                    </section>
                    {!r.isPast && <RaceWeatherBlock weather={p.weather} />}
                    <SourcesList sources={r.sources} lockedFields={r.lockedFields} />
                </div>
            </div>
        </div>
    );
}
