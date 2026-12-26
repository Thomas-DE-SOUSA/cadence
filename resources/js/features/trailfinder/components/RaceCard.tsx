import { MapPin, Mountain } from 'lucide-react';
import { dateBadge, eventsDistances, formatAway } from '../domain/format';
import type { RaceSummary } from '../domain/types';
import { ParticipatedBadge, RaceKindBadge, RegistrationBadge, TargetedBadge } from './Badges';

/**
 * A race of the list: its date tile, name, town and distance from the address,
 * type, event distances and steepest climb, and registration. The whole card
 * opens the race page.
 */
export function RaceCard({ race: r, onOpen, selected = false }: { race: RaceSummary; onOpen?: (editionId: string) => void; selected?: boolean }) {
    const badge = dateBadge(r.date);
    const maxGain = Math.max(0, ...r.events.map((e) => e.elevationGainMeters ?? 0));
    const kinds = [...new Set(r.events.map((e) => e.kind))];
    return (
        <button
            onClick={() => onOpen?.(r.editionId)}
            className={`flex w-full gap-3 rounded-2xl border bg-white p-2.5 text-left transition-colors active:bg-neutral-50 ${selected ? 'border-brand-400 ring-1 ring-brand-200' : 'border-neutral-200'} ${r.isPast ? 'opacity-75' : ''}`}
        >
            <span
                className={`flex size-15 shrink-0 flex-col items-center justify-center rounded-[14px] ${r.isPast ? 'bg-neutral-100 text-neutral-500' : 'bg-brand-50 text-brand-700'}`}
            >
                <span className="text-xl font-extrabold leading-none">{badge.day}</span>
                <span className="mt-0.5 text-[11px] font-bold">{badge.month}</span>
            </span>
            <span className="flex min-w-0 flex-1 flex-col gap-1">
                <span className="flex items-start justify-between gap-2">
                    <span className="line-clamp-2 text-[15px] font-semibold leading-snug text-neutral-900">{r.name}</span>
                    {r.targeted ? <TargetedBadge /> : r.participated ? <ParticipatedBadge /> : null}
                </span>
                <span className="flex items-center gap-1 truncate text-[13px] text-neutral-500">
                    <MapPin size={12} className="shrink-0" />
                    <span className="truncate">
                        {r.city} · à {formatAway(r.distanceFromOriginMeters)}
                    </span>
                </span>
                <span className="flex flex-wrap items-center gap-1.5">
                    {kinds.map((k) => (
                        <RaceKindBadge key={k} kind={k} />
                    ))}
                    <span className="text-xs font-semibold text-neutral-700">{eventsDistances(r.events)}</span>
                    {maxGain > 0 && (
                        <span className="inline-flex items-center gap-0.5 text-xs text-neutral-500">
                            <Mountain size={12} /> {maxGain.toLocaleString('fr-FR')} m
                        </span>
                    )}
                    {!r.isPast && r.registration !== 'NOT_OPEN' && r.registration !== 'UNKNOWN' && <RegistrationBadge status={r.registration} compact />}
                </span>
            </span>
        </button>
    );
}
