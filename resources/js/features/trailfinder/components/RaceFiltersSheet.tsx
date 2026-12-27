import { LocateFixed, MapPin } from 'lucide-react';
import type { ReactNode } from 'react';
import { BottomSheet } from '@/components/ui/BottomSheet';
import { KIND_LABEL } from '../domain/format';
import type { RaceKind, RaceSearchCriteria } from '../domain/types';

const KINDS: RaceKind[] = ['ROAD', 'TRAIL', 'ULTRA', 'CROSS'];
/** Distance presets, in km — the common race formats. */
const DISTANCES: { label: string; min: number | null; max: number | null }[] = [
    { label: '< 10 km', min: null, max: 9.9 },
    { label: '10 – 20 km', min: 10, max: 20 },
    { label: 'Semi · 20 – 30', min: 20, max: 30 },
    { label: '30 – 50 km', min: 30, max: 50 },
    { label: '50 km +', min: 50, max: null },
];
const input = 'h-11 w-full rounded-xl border border-neutral-200 bg-white px-3 text-base text-neutral-900 outline-none focus:border-brand-500/60';

function Group({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="border-b border-neutral-100 py-4 last:border-0">
            <h3 className="mb-2.5 text-[13px] font-bold uppercase tracking-wide text-neutral-500">{title}</h3>
            {children}
        </section>
    );
}

function Option({ on, label, onClick }: { on: boolean; label: string; onClick?: () => void }) {
    return (
        <button
            type="button"
            aria-pressed={on}
            onClick={onClick}
            className={`h-9 rounded-lg border px-3 text-sm font-semibold ${on ? 'border-brand-500 bg-brand-500 text-white' : 'border-neutral-200 bg-white text-neutral-700'}`}
        >
            {label}
        </button>
    );
}

function Switch({ on, label, onChange }: { on: boolean; label: string; onChange?: (v: boolean) => void }) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={on}
            onClick={() => onChange?.(!on)}
            className="flex w-full items-center justify-between py-1.5 text-[15px] text-neutral-800"
        >
            {label}
            <span className={`relative h-7 w-12 rounded-full transition-colors ${on ? 'bg-brand-500' : 'bg-neutral-200'}`}>
                <span className={`absolute top-0.5 h-6 w-6 rounded-full bg-white shadow transition-all ${on ? 'left-[22px]' : 'left-0.5'}`} />
            </span>
        </button>
    );
}

export interface Place {
    label: string;
    latitude: number;
    longitude: number;
}

/** The "Filtres" sheet: where, when, how long, how steep, which kind; "Voir N courses" applies. */
export function RaceFiltersSheet({
    open,
    criteria: c,
    resultCount,
    onChange,
    onClear,
    onClose,
    onCancel,
    places = [],
    onPickPlace,
    onLocate,
    applyLabel,
}: {
    open: boolean;
    criteria: RaceSearchCriteria;
    resultCount: number;
    onChange?: (patch: Partial<RaceSearchCriteria>) => void;
    onClear?: () => void;
    /** Applies the filters (the footer button). */
    onClose?: () => void;
    /** "Annuler", or a tap outside: back to the filters as they were when the sheet opened. */
    onCancel?: () => void;
    /** Places matching what is typed in "Autour de". */
    places?: Place[];
    onPickPlace?: (place: Place) => void;
    /** "Ma position" — absent when the device cannot locate. */
    onLocate?: () => void;
    /** Label of the button that applies the filters (default "Voir N courses"). */
    applyLabel?: string;
}) {
    return (
        <BottomSheet
            open={open}
            title="Filtres"
            onClose={onCancel ?? onClose}
            footer={
                <div className="flex gap-2">
                    <button onClick={onClear} className="h-12 rounded-xl px-4 text-[15px] font-semibold text-neutral-600">
                        Effacer
                    </button>
                    <button onClick={onClose} className="h-12 flex-1 rounded-xl bg-brand-500 text-[15px] font-bold text-white">
                        {applyLabel ?? `Voir ${resultCount} course${resultCount > 1 ? 's' : ''}`}
                    </button>
                </div>
            }
        >
            <Group title="Autour de">
                <div className="relative">
                    <MapPin size={16} className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-brand-600" />
                    <input
                        className={`${input} pl-9 pr-11`}
                        value={c.originLabel}
                        onChange={(e) => onChange?.({ originLabel: e.target.value })}
                        placeholder="Une adresse, une ville"
                    />
                    {onLocate && (
                        <button
                            onClick={onLocate}
                            className="absolute right-1.5 top-1/2 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-lg text-neutral-500"
                            aria-label="Ma position"
                        >
                            <LocateFixed size={17} />
                        </button>
                    )}
                </div>
                {places.length > 0 && (
                    <ul className="mt-1.5 divide-y divide-neutral-100 overflow-hidden rounded-xl border border-neutral-200 bg-white">
                        {places.map((pl) => (
                            <li key={`${pl.label}${pl.latitude}`}>
                                <button
                                    onClick={() => onPickPlace?.(pl)}
                                    className="flex w-full items-center gap-2 px-3 py-2.5 text-left text-[15px] text-neutral-800 active:bg-neutral-50"
                                >
                                    <MapPin size={15} className="shrink-0 text-neutral-400" /> {pl.label}
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                <div className="mt-3 flex items-center gap-3">
                    <input
                        type="range"
                        min={5}
                        max={300}
                        step={5}
                        value={c.radiusKm}
                        onChange={(e) => onChange?.({ radiusKm: Number(e.target.value) })}
                        className="flex-1 accent-brand-500"
                    />
                    <span className="w-16 text-right text-[15px] font-bold tabular-nums">{c.radiusKm} km</span>
                </div>
            </Group>
            <Group title="Quand">
                <div className="grid grid-cols-2 gap-2">
                    <input type="date" className={input} value={c.from ?? ''} onChange={(e) => onChange?.({ from: e.target.value || null })} aria-label="Du" />
                    <input type="date" className={input} value={c.to ?? ''} onChange={(e) => onChange?.({ to: e.target.value || null })} aria-label="Au" />
                </div>
            </Group>
            <Group title="Distance">
                <div className="flex flex-wrap gap-2">
                    {DISTANCES.map((d) => {
                        const on = c.minDistanceKm === d.min && c.maxDistanceKm === d.max;
                        return (
                            <Option
                                key={d.label}
                                on={on}
                                label={d.label}
                                onClick={() => onChange?.(on ? { minDistanceKm: null, maxDistanceKm: null } : { minDistanceKm: d.min, maxDistanceKm: d.max })}
                            />
                        );
                    })}
                </div>
            </Group>
            <Group title="Dénivelé max">
                <div className="flex flex-wrap gap-2">
                    {[300, 800, 1500].map((g) => (
                        <Option
                            key={g}
                            on={c.maxElevationGain === g}
                            label={`≤ ${g.toLocaleString('fr-FR')} m`}
                            onClick={() => onChange?.({ maxElevationGain: c.maxElevationGain === g ? null : g })}
                        />
                    ))}
                </div>
            </Group>
            <Group title="Type">
                <div className="flex flex-wrap gap-2">
                    {KINDS.map((k) => {
                        const on = c.kinds.includes(k);
                        return (
                            <Option
                                key={k}
                                on={on}
                                label={KIND_LABEL[k]}
                                onClick={() => onChange?.({ kinds: on ? c.kinds.filter((x) => x !== k) : [...c.kinds, k] })}
                            />
                        );
                    })}
                </div>
            </Group>
            <Group title="Afficher">
                <Switch on={c.openOnly} label="Inscriptions ouvertes seulement" onChange={(v) => onChange?.({ openOnly: v })} />
                <Switch on={c.includePast} label="Les courses passées aussi" onChange={(v) => onChange?.({ includePast: v })} />
            </Group>
        </BottomSheet>
    );
}
