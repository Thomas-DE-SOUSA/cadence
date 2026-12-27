import { CalendarClock, MapPin, Mountain } from 'lucide-react';

import { Section } from '@/components/ui/Section';

export interface PrepRace {
    raceId: string;
    date: string;
    name: string;
    city: string;
    distanceKm: number;
    eventName: string;
    distanceMeters: number;
    elevationGainMeters: number | null;
    weeksBefore: number;
}

const day = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short' });
const km = (m: number) => `${(m / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} km`;

/** Shorter races of the same terrain, some weeks before the goal race. Pure view. */
export function PrepRacesView({
    races,
    place,
    loading,
    onOpen,
    onChoosePlace,
}: {
    races: PrepRace[];
    place: string | null;
    loading?: boolean;
    onOpen?: (r: PrepRace) => void;
    onChoosePlace?: () => void;
}) {
    return (
        <Section title="Courses de préparation" icon={CalendarClock}>
            {place === null ? (
                <p className="text-sm text-neutral-600">
                    Cherche d'abord des courses autour de chez toi dans{' '}
                    <button onClick={onChoosePlace} className="cursor-pointer font-semibold text-brand-600 underline-offset-2 hover:underline">
                        Courses
                    </button>{' '}
                    : les courses de préparation seront proposées autour de ce lieu.
                </p>
            ) : loading ? (
                <p className="text-sm text-neutral-500">Recherche…</p>
            ) : races.length === 0 ? (
                <p className="text-sm text-neutral-600">
                    Aucune course plus courte, du même terrain, à moins de 80 km de {place} dans les semaines qui précèdent.
                </p>
            ) : (
                <>
                    <p className="mb-2 text-xs text-neutral-500">
                        Plus courtes, même terrain, à moins de 80 km de {place} : un test d'allure en conditions de course.
                    </p>
                    <ul className="divide-y divide-neutral-100">
                        {races.map((r) => (
                            <li key={`${r.raceId}-${r.date}`}>
                                <button onClick={() => onOpen?.(r)} className="flex w-full cursor-pointer items-center gap-3 py-2.5 text-left">
                                    <span className="w-14 shrink-0 text-center text-xs font-bold text-brand-600">
                                        {r.weeksBefore} sem.
                                        <br />
                                        avant
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-sm font-semibold text-neutral-900">{r.name}</span>
                                        <span className="flex flex-wrap items-center gap-x-2 text-xs text-neutral-500">
                                            <span>{day(r.date)}</span>
                                            <span className="inline-flex items-center gap-0.5">
                                                <MapPin size={11} /> {r.city} · {r.distanceKm} km
                                            </span>
                                        </span>
                                    </span>
                                    <span className="shrink-0 text-right text-sm font-semibold text-neutral-800">
                                        {km(r.distanceMeters)}
                                        {r.elevationGainMeters !== null && (
                                            <span className="flex items-center justify-end gap-0.5 text-[11px] font-normal text-neutral-500">
                                                <Mountain size={11} /> {r.elevationGainMeters} m
                                            </span>
                                        )}
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </Section>
    );
}
