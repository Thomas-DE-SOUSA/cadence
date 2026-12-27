import { Search } from 'lucide-react';
import { BottomSheet } from '@/components/ui/BottomSheet';

export interface PickableRace {
    raceId: string;
    name: string;
    city: string;
    date: string;
    events: { name: string; distanceMeters: number; elevationGainMeters: number | null }[];
}

export interface RacePickerSheetProps {
    open: boolean;
    query: string;
    races: PickableRace[];
    searching?: boolean;
    /** raceId|date of the race being picked. */
    selected: string | null;
    eventMeters: number | null;
    saving?: boolean;
    onQueryChange?: (q: string) => void;
    onSelect?: (key: string) => void;
    onEvent?: (meters: number) => void;
    onClose?: () => void;
    onSubmit?: () => void;
}

const dateLabel = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });

/** "Choisir la course": find a catalogued race by its name, then pick the event. */
export function RacePickerSheet(p: RacePickerSheetProps) {
    const chosen = p.races.find((r) => `${r.raceId}|${r.date}` === p.selected) ?? null;

    return (
        <BottomSheet
            open={p.open}
            onClose={p.onClose}
            title="Choisir la course"
            action={{ label: p.saving ? 'Enregistrement…' : 'Rattacher', onClick: p.onSubmit, disabled: !chosen || p.eventMeters === null || p.saving }}
        >
            <div className="space-y-3">
                <div className="relative">
                    <Search size={15} className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-neutral-400" />
                    <input
                        autoFocus
                        value={p.query}
                        onChange={(e) => p.onQueryChange?.(e.target.value)}
                        placeholder="Nom de la course ou ville"
                        className="h-11 w-full rounded-xl border border-neutral-200 bg-white pl-8 pr-3 text-base outline-none focus:border-brand-500/60"
                    />
                </div>
                {p.query.trim().length >= 2 && !p.searching && p.races.length === 0 && (
                    <p className="text-sm text-neutral-500">Aucune course à venir de ce nom dans le catalogue.</p>
                )}
                <ul className="max-h-[45vh] space-y-2 overflow-y-auto">
                    {p.races.map((r) => {
                        const key = `${r.raceId}|${r.date}`;
                        const active = key === p.selected;
                        return (
                            <li key={key} className={`rounded-xl border ${active ? 'border-brand-500/60 bg-brand-500/5' : 'border-neutral-200'}`}>
                                <button onClick={() => p.onSelect?.(key)} className="w-full cursor-pointer px-3 py-2.5 text-left">
                                    <span className="block text-sm font-semibold">{r.name}</span>
                                    <span className="block text-xs text-neutral-500">
                                        {r.city} · {dateLabel(r.date)}
                                    </span>
                                </button>
                                {active && (
                                    <div className="flex flex-wrap gap-1.5 px-3 pb-3">
                                        {r.events.map((e) => (
                                            <button
                                                key={e.distanceMeters}
                                                onClick={() => p.onEvent?.(e.distanceMeters)}
                                                className={`cursor-pointer rounded-full border px-3 py-1 text-xs font-medium ${
                                                    p.eventMeters === e.distanceMeters ? 'border-brand-500 bg-brand-500 text-white' : 'border-neutral-200'
                                                }`}
                                            >
                                                {e.name}
                                                {e.elevationGainMeters !== null && <span className="opacity-70"> · {e.elevationGainMeters} m D+</span>}
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            </div>
        </BottomSheet>
    );
}
