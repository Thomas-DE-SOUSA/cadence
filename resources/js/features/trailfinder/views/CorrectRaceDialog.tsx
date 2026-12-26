import { Lock, Plus, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { BottomSheet } from '@/components/ui/BottomSheet';

export interface CorrectableEvent {
    /** Local key (an event may be new). */
    key: string;
    name: string;
    distanceKm: string;
    elevationGain: string;
}

export interface RaceCorrectionValues {
    name: string;
    date: string;
    city: string;
    officialUrl: string;
    registrationUrl: string;
    events: CorrectableEvent[];
}

export interface CorrectRaceDialogProps {
    open: boolean;
    values: RaceCorrectionValues;
    /** Keys of the fields already corrected by hand (name, date, city, officialUrl, registrationUrl, events). */
    lockedFields: string[];
    saving?: boolean;
    /** field = a key of RaceCorrectionValues, or "<event key>.name|distanceKm|elevationGain". */
    onChange?: (field: string, value: string) => void;
    onAddEvent?: () => void;
    onRemoveEvent?: (key: string) => void;
    onClose?: () => void;
    onSubmit?: () => void;
}

const input = 'h-11 w-full rounded-xl border bg-white px-3 text-base text-neutral-900 outline-none focus:border-brand-500/60';

/** "Corriger" — fix wrong data by hand; a corrected field is locked against the nightly sync. */
export function CorrectRaceDialog(p: CorrectRaceDialogProps) {
    const locked = (k: string) => p.lockedFields.includes(k);
    const field = (key: string, label: string, value: string, type = 'text', lockKey = key): ReactNode => (
        <label className="block">
            <span className="mb-1 flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-neutral-500">
                {label}
                {locked(lockKey) && <Lock size={11} className="text-amber-500" />}
            </span>
            <input
                type={type}
                inputMode={type === 'number' ? 'decimal' : undefined}
                className={`${input} ${locked(lockKey) ? 'border-amber-300 bg-amber-50/40' : 'border-neutral-200'}`}
                value={value}
                onChange={(e) => p.onChange?.(key, e.target.value)}
            />
        </label>
    );

    return (
        <BottomSheet
            open={p.open}
            onClose={p.onClose}
            title="Corriger"
            action={{ label: p.saving ? 'Envoi…' : 'Enregistrer', onClick: p.onSubmit, disabled: p.saving }}
        >
            <div className="space-y-4">
                <div className="space-y-3">
                    {field('name', 'Nom', p.values.name)}
                    <div className="grid grid-cols-2 gap-2">
                        {field('date', 'Date', p.values.date, 'date')}
                        {field('city', 'Ville', p.values.city)}
                    </div>
                    {field('officialUrl', 'Site officiel', p.values.officialUrl, 'url')}
                    {field('registrationUrl', 'Inscription', p.values.registrationUrl, 'url')}
                </div>
                <div>
                    <p className="mb-1.5 flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-neutral-500">
                        Épreuves {locked('events') && <Lock size={11} className="text-amber-500" />}
                    </p>
                    <div className="space-y-2">
                        {p.values.events.map((e) => (
                            <div key={e.key} className="grid grid-cols-[1fr_1fr_auto] items-end gap-2 rounded-xl bg-neutral-50 p-2.5">
                                <div className="col-span-2">{field(`${e.key}.name`, 'Épreuve', e.name, 'text', 'events')}</div>
                                <button
                                    onClick={() => p.onRemoveEvent?.(e.key)}
                                    className="flex h-11 w-11 items-center justify-center rounded-xl text-neutral-400 hover:text-rose-600"
                                    aria-label={`Retirer ${e.name || 'cette épreuve'}`}
                                >
                                    <X size={17} />
                                </button>
                                {field(`${e.key}.distanceKm`, 'km', e.distanceKm, 'number', 'events')}
                                {field(`${e.key}.elevationGain`, 'D+ (m)', e.elevationGain, 'number', 'events')}
                            </div>
                        ))}
                        <button
                            onClick={p.onAddEvent}
                            className="flex h-11 w-full items-center justify-center gap-1.5 rounded-xl border border-dashed border-neutral-300 text-sm font-semibold text-neutral-600"
                        >
                            <Plus size={16} /> Ajouter une épreuve
                        </button>
                    </div>
                </div>
                <p className="flex items-start gap-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-700">
                    <Lock size={13} className="mt-0.5 shrink-0" />
                    Les champs que tu modifies sont verrouillés : la synchro de la nuit ne les écrasera plus.
                </p>
            </div>
        </BottomSheet>
    );
}
