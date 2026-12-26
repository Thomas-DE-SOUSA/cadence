import { FileUp, Lock } from 'lucide-react';
import type { ReactNode } from 'react';
import { BottomSheet } from '@/components/ui/BottomSheet';

export interface CorrectableEvent {
    id: string;
    name: string;
    distanceKm: string;
    elevationGain: string;
    hasTrack: boolean;
}

export interface CorrectRaceDialogProps {
    open: boolean;
    raceName: string;
    date: string;
    city: string;
    officialUrl: string;
    events: CorrectableEvent[];
    /** Keys of the fields edited by hand (already, or in this dialog). */
    lockedFields: string[];
    onChange?: (field: string, value: string) => void;
    onUploadTrack?: (eventId: string) => void;
    onClose?: () => void;
    onSubmit?: () => void;
}

const input = 'h-11 w-full rounded-xl border bg-white px-3 text-base text-neutral-900 outline-none focus:border-brand-500/60';

/** "Corriger" — fix wrong data by hand; a corrected field is locked against the nightly sync. */
export function CorrectRaceDialog(p: CorrectRaceDialogProps) {
    const locked = (k: string) => p.lockedFields.includes(k);
    const field = (key: string, label: string, value: string, type = 'text'): ReactNode => (
        <label className="block">
            <span className="mb-1 flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-neutral-500">
                {label}
                {locked(key) && <Lock size={11} className="text-amber-500" />}
            </span>
            <input
                type={type}
                className={`${input} ${locked(key) ? 'border-amber-300 bg-amber-50/40' : 'border-neutral-200'}`}
                value={value}
                onChange={(e) => p.onChange?.(key, e.target.value)}
            />
        </label>
    );

    return (
        <BottomSheet open={p.open} onClose={p.onClose} title="Corriger" action={{ label: 'Enregistrer', onClick: p.onSubmit }}>
            <div className="space-y-4">
                <div className="space-y-3">
                    {field('date', 'Date', p.date, 'date')}
                    {field('city', 'Ville', p.city)}
                    <div>{field('officialUrl', 'Site officiel', p.officialUrl, 'url')}</div>
                </div>
                <div>
                    <p className="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-neutral-500">Épreuves</p>
                    <div className="space-y-2">
                        {p.events.map((e) => (
                            <div key={e.id} className="grid grid-cols-[1fr_1fr_auto] items-end gap-2 rounded-xl bg-neutral-50 p-2.5">
                                <div className="col-span-3">{field(`${e.id}.name`, 'Épreuve', e.name)}</div>
                                {field(`${e.id}.distance`, 'km', e.distanceKm)}
                                {field(`${e.id}.gain`, 'D+ (m)', e.elevationGain)}
                                <button
                                    onClick={() => p.onUploadTrack?.(e.id)}
                                    title={e.hasTrack ? 'Remplacer le GPX' : 'Ajouter le GPX'}
                                    className={`inline-flex h-11 items-center gap-1 rounded-xl border bg-white px-3 text-sm font-medium ${locked(`${e.id}.track`) ? 'border-amber-300 bg-amber-50 text-amber-700' : 'border-neutral-200 text-neutral-600 hover:bg-neutral-50'}`}
                                >
                                    <FileUp size={14} /> GPX
                                </button>
                            </div>
                        ))}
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
