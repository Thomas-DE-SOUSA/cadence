import { ListFilter, MapPin, X } from 'lucide-react';

export interface FilterChip {
    key: string;
    label: string;
}

const CHIP = 'inline-flex h-8 flex-none items-center gap-1.5 rounded-lg text-[13px] font-semibold';

/**
 * One "Filtres" button, the address + radius, then each chosen filter as a chip
 * removed with one touch. Scrolls sideways when it does not fit.
 */
export function RaceFilterBar({
    originLabel,
    radiusKm,
    chips,
    onOpenFilters,
    onRemove,
}: {
    originLabel: string;
    radiusKm: number;
    chips: FilterChip[];
    onOpenFilters?: () => void;
    onRemove?: (key: string) => void;
}) {
    const filtered = chips.length > 0;
    return (
        <div className="-mx-4 flex items-center gap-2 overflow-x-auto px-4 py-1.5 [scrollbar-width:none]">
            <button
                onClick={onOpenFilters}
                className={`${CHIP} px-3 ${filtered ? 'bg-brand-500 text-white' : 'border border-neutral-200 bg-white text-neutral-700'}`}
            >
                <ListFilter size={15} /> {filtered ? `Filtres · ${chips.length}` : 'Filtres'}
            </button>
            <button onClick={onOpenFilters} className={`${CHIP} border border-brand-200 bg-brand-50 px-3 text-brand-700`}>
                <MapPin size={14} /> {originLabel} · {radiusKm} km
            </button>
            {chips.map((c) => (
                <button
                    key={c.key}
                    onClick={() => onRemove?.(c.key)}
                    className={`${CHIP} border border-neutral-200 bg-white pl-3 pr-2.5 text-neutral-800`}
                    aria-label={`Retirer ${c.label}`}
                >
                    {c.label} <X size={14} className="text-neutral-400" />
                </button>
            ))}
        </div>
    );
}
