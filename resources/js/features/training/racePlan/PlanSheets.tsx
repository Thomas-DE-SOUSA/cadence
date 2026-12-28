import { Lock, Minus, Plus, Trash2, Unlock } from 'lucide-react';
import { useState } from 'react';
import { BottomSheet } from '@/components/ui/BottomSheet';
import { clock, parseClock } from '../objectives';
import { type Marker, MARKER_KINDS, type MarkerKind, type PaceSlice, rebalance, signedPace, sliceLabel } from './domain';
import { MARKER_ICON } from './PaceProfile';

const field =
    'w-full rounded-xl border border-neutral-200 bg-white px-4 py-3 text-center text-2xl font-bold tabular-nums text-neutral-900 outline-none focus:border-brand-400';
const step = 'flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-neutral-100 text-neutral-700 active:bg-neutral-200';

/** New target time: typed, or nudged by ±1/±5 min. */
export function TargetSheet({
    open,
    seconds,
    distanceMeters,
    onClose,
    onSave,
}: {
    open: boolean;
    seconds: number;
    distanceMeters: number;
    onClose: () => void;
    onSave: (s: number) => void;
}) {
    const [value, setValue] = useState(clock(seconds));
    const s = parseClock(value);
    const nudge = (d: number) => setValue(clock(Math.max(60, s + d)));
    return (
        <BottomSheet open={open} title="Chrono visé" onClose={onClose} action={{ label: 'OK', disabled: s < 60, onClick: () => onSave(s) }}>
            <input value={value} onChange={(e) => setValue(e.target.value)} inputMode="numeric" className={field} aria-label="Chrono visé (h:mm:ss)" />
            <p className="mt-2 text-center text-sm text-neutral-500">soit {clock(s / (distanceMeters / 1000))}/km de moyenne</p>
            <div className="mt-4 grid grid-cols-4 gap-2">
                {[-300, -60, 60, 300].map((d) => (
                    <button
                        key={d}
                        onClick={() => nudge(d)}
                        className="rounded-xl bg-neutral-100 py-2.5 text-sm font-semibold text-neutral-700 active:bg-neutral-200"
                    >
                        {d < 0 ? '−' : '+'}
                        {Math.abs(d) / 60} min
                    </button>
                ))}
            </div>
            <p className="mt-4 text-sm text-neutral-500">
                Les allures se recalculent en gardant les montées plus lentes et les descentes plus rapides. Les allures fixées ne bougent pas.
            </p>
        </BottomSheet>
    );
}

/** One kilometre: its pace, fixed by hand or not, and what it does to the others. */
export function SliceSheet({
    open,
    slice,
    base,
    target,
    locks,
    onClose,
    onSave,
}: {
    open: boolean;
    slice: PaceSlice;
    base: PaceSlice[];
    target: number;
    locks: Record<number, number>;
    onClose: () => void;
    onSave: (pace: number | null) => void;
}) {
    const [pace, setPace] = useState(Math.round(slice.paceSecondsPerKm));
    const trial = rebalance(base, target, { ...locks, [slice.fromMeters]: pace });
    const before = rebalance(base, target, locks);
    const delta = trial.freeDeltaSeconds - before.freeDeltaSeconds;
    return (
        <BottomSheet
            open={open}
            title={sliceLabel(slice)}
            onClose={onClose}
            action={{ label: 'Fixer', disabled: !trial.feasible, onClick: () => onSave(pace) }}
        >
            <p className="text-center text-sm text-neutral-500">
                {slice.gainMeters + slice.lossMeters > 0 ? `+${slice.gainMeters} m / −${slice.lossMeters} m · ` : ''}passage {clock(slice.elapsedSeconds)}
            </p>
            <div className="mt-3 flex items-center gap-3">
                <button onClick={() => setPace((p) => p - 5)} className={step} aria-label="5 secondes plus vite">
                    <Minus size={18} />
                </button>
                <input
                    value={clock(pace)}
                    onChange={(e) => setPace(parseClock(e.target.value) || pace)}
                    inputMode="numeric"
                    className={field}
                    aria-label="Allure (min:s par km)"
                />
                <button onClick={() => setPace((p) => p + 5)} className={step} aria-label="5 secondes plus lent">
                    <Plus size={18} />
                </button>
            </div>
            <p className="mt-1 text-center text-xs text-neutral-400">min/km</p>

            <div className={`mt-4 rounded-xl px-4 py-3 text-sm ${trial.feasible ? 'bg-brand-50 text-neutral-700' : 'bg-red-50 text-red-700'}`}>
                {trial.feasible ? (
                    Math.abs(delta) < 0.5 ? (
                        'Rien ne change ailleurs.'
                    ) : (
                        <>
                            Pour garder <b className="tabular-nums">{clock(target)}</b>, les autres km passent à{' '}
                            <b className="tabular-nums">{signedPace(delta)}/km</b> {delta > 0 ? '(plus lents)' : '(plus rapides)'}.
                        </>
                    )
                ) : (
                    'Impossible de garder le chrono avec cette allure : change plutôt le chrono visé.'
                )}
            </div>

            {slice.locked && (
                <button
                    onClick={() => onSave(null)}
                    className="mt-3 flex w-full items-center justify-center gap-1.5 rounded-xl py-3 text-[15px] font-semibold text-neutral-600 ring-1 ring-neutral-200"
                >
                    <Unlock size={16} /> Libérer ce km
                </button>
            )}
            {!slice.locked && (
                <p className="mt-3 flex items-start gap-1.5 text-xs text-neutral-500">
                    <Lock size={13} className="mt-0.5 shrink-0" /> Une allure fixée ne bouge plus quand le chrono ou les autres km changent.
                </p>
            )}
        </BottomSheet>
    );
}

/** Add or edit a marker: aid station, gel or watch-out, at a distance. */
export function MarkerSheet({
    open,
    marker,
    atMeters,
    distanceMeters,
    onClose,
    onSave,
    onRemove,
}: {
    open: boolean;
    marker: Marker | null;
    atMeters: number;
    distanceMeters: number;
    onClose: () => void;
    onSave: (m: Marker) => void;
    onRemove: (id: string) => void;
}) {
    const [kind, setKind] = useState<MarkerKind>(marker?.kind ?? 'AID');
    const [at, setAt] = useState(((marker?.atMeters ?? atMeters) / 1000).toLocaleString('fr-FR'));
    const [label, setLabel] = useState(marker?.label ?? '');
    const meters = Math.round(parseFloat(at.replace(',', '.')) * 1000);
    const valid = meters > 0 && meters <= distanceMeters;
    const fallback = MARKER_KINDS.find((k) => k.value === kind)?.label ?? '';
    return (
        <BottomSheet
            open={open}
            title={marker ? 'Repère' : 'Nouveau repère'}
            onClose={onClose}
            action={{
                label: marker ? 'OK' : 'Ajouter',
                disabled: !valid,
                onClick: () => onSave({ id: marker?.id ?? `m-${Date.now()}`, atMeters: meters, kind, label: label.trim() || fallback }),
            }}
        >
            <div className="grid grid-cols-3 gap-2">
                {MARKER_KINDS.map((k) => {
                    const Icon = MARKER_ICON[k.value];
                    const on = k.value === kind;
                    return (
                        <button
                            key={k.value}
                            onClick={() => setKind(k.value)}
                            className={`flex flex-col items-center gap-1 rounded-xl py-3 text-sm font-semibold ${on ? 'bg-brand-500 text-white' : 'bg-neutral-100 text-neutral-600'}`}
                        >
                            <Icon size={18} /> {k.label}
                        </button>
                    );
                })}
            </div>
            <label className="mt-4 block text-sm font-semibold text-neutral-700">
                Au km
                <input
                    value={at}
                    onChange={(e) => setAt(e.target.value)}
                    inputMode="decimal"
                    className="mt-1 w-full rounded-xl border border-neutral-200 px-4 py-3 text-base outline-none focus:border-brand-400"
                />
            </label>
            <label className="mt-3 block text-sm font-semibold text-neutral-700">
                Note
                <input
                    value={label}
                    onChange={(e) => setLabel(e.target.value)}
                    placeholder={kind === 'AID' ? 'Ravito eau + coca' : kind === 'GEL' ? 'Gel n°2' : 'Descente technique, racines'}
                    className="mt-1 w-full rounded-xl border border-neutral-200 px-4 py-3 text-base outline-none focus:border-brand-400"
                />
            </label>
            {marker && (
                <button
                    onClick={() => onRemove(marker.id)}
                    className="mt-5 flex w-full items-center justify-center gap-1.5 rounded-xl py-3 text-[15px] font-semibold text-red-600 ring-1 ring-red-100"
                >
                    <Trash2 size={16} /> Supprimer le repère
                </button>
            )}
        </BottomSheet>
    );
}

/** Start time of the race, for clock times along the course. */
export function StartSheet({ open, value, onClose, onSave }: { open: boolean; value: string | null; onClose: () => void; onSave: (v: string | null) => void }) {
    const [time, setTime] = useState(value ?? '09:30');
    return (
        <BottomSheet open={open} title="Heure de départ" onClose={onClose} action={{ label: 'OK', onClick: () => onSave(time) }}>
            <input type="time" value={time} onChange={(e) => setTime(e.target.value)} className={field} aria-label="Heure de départ" />
            <p className="mt-3 text-sm text-neutral-500">
                Sert à afficher l'heure réelle de chaque passage : pour toi, et pour ceux qui viennent t'encourager.
            </p>
            {value && (
                <button onClick={() => onSave(null)} className="mt-4 w-full rounded-xl py-3 text-[15px] font-semibold text-neutral-600 ring-1 ring-neutral-200">
                    Je ne sais pas encore
                </button>
            )}
        </BottomSheet>
    );
}

const GEL_OPTIONS = [
    { minutes: 30, hint: 'Gros besoin, ou estomac habitué' },
    { minutes: 40, hint: 'Recommandé sur 2h–2h30' },
    { minutes: 45, hint: 'Estomac sensible' },
    { minutes: 0, hint: "Pas de gels (eau ou boisson d'effort)" },
];

/** How often to take a gel; 0 turns the automatic plan off. */
export function NutritionSheet({ open, value, onClose, onSave }: { open: boolean; value: number; onClose: () => void; onSave: (minutes: number) => void }) {
    return (
        <BottomSheet open={open} title="Nutrition" onClose={onClose}>
            <div className="space-y-2">
                {GEL_OPTIONS.map((o) => (
                    <button
                        key={o.minutes}
                        onClick={() => onSave(o.minutes)}
                        className={`flex w-full items-center justify-between rounded-xl px-4 py-3 text-left ring-1 ${value === o.minutes ? 'bg-brand-50 ring-brand-300' : 'bg-white ring-neutral-200'}`}
                    >
                        <span>
                            <span className="block text-[15px] font-semibold text-neutral-900">
                                {o.minutes ? `1 gel toutes les ${o.minutes} min` : 'Pas de gels'}
                            </span>
                            <span className="block text-xs text-neutral-500">{o.hint}</span>
                        </span>
                        {value === o.minutes && <span className="text-sm font-bold text-brand-600">✓</span>}
                    </button>
                ))}
            </div>
            <p className="mt-4 text-sm text-neutral-500">
                Les gels se placent tout seuls sur le parcours, d'après tes temps de passage. Ajoute les ravitos officiels avec « + Repère ».
            </p>
        </BottomSheet>
    );
}
