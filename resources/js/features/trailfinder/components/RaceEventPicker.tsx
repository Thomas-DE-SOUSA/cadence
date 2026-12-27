import { Stat, StatRow } from '@/components/ui/Stat';
import { formatKm, gainMissingMatters } from '../domain/format';
import type { RaceEventDetail } from '../domain/types';

/** Events of the edition as chips (scroll sideways), then the chosen one's key figures. */
export function RaceEventPicker({ events, selected, onSelect }: { events: RaceEventDetail[]; selected: RaceEventDetail; onSelect?: (id: string) => void }) {
    return (
        <div>
            <div className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none]">
                {events.map((e) => {
                    const on = e.id === selected.id;
                    return (
                        <button
                            key={e.id}
                            onClick={() => onSelect?.(e.id)}
                            aria-pressed={on}
                            className={`h-10 flex-none rounded-xl border px-4 text-[15px] font-bold ${on ? 'border-brand-500 bg-brand-500 text-white' : 'border-neutral-200 bg-white text-neutral-700'}`}
                        >
                            {e.name}
                        </button>
                    );
                })}
            </div>
            <StatRow className="mt-2 grid-cols-4">
                <Stat value={formatKm(selected.distanceMeters).replace(' km', '')} label="km" />
                {selected.elevationGainMeters === null && !gainMissingMatters(selected.kind) ? (
                    <Stat value="Route" label="terrain" />
                ) : (
                    <Stat value={selected.elevationGainMeters !== null ? selected.elevationGainMeters.toLocaleString('fr-FR') : '—'} label="m D+" />
                )}
                <Stat value={selected.startTime ?? '—'} label="départ" />
                <Stat value={selected.priceEuros !== null ? `${selected.priceEuros} €` : '—'} label="prix" />
            </StatRow>
        </div>
    );
}
