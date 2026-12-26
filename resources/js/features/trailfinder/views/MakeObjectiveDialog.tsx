import { CalendarRange, Sparkles, Target } from 'lucide-react';
import type { ReactNode } from 'react';
import { BottomSheet } from '@/components/ui/BottomSheet';
import { formatGain, formatKm, formatRaceDate } from '../domain/format';
import type { RaceEventSummary } from '../domain/types';

export interface MakeObjectiveDialogProps {
    open: boolean;
    raceName: string;
    raceDate: string;
    events: RaceEventSummary[];
    eventId: string;
    priority: 'A' | 'B' | 'C';
    goalTime: string;
    startDate: string;
    weeks: number;
    onChange?: (
        patch: Partial<{
            eventId: string;
            priority: 'A' | 'B' | 'C';
            goalTime: string;
            startDate: string;
        }>,
    ) => void;
    onClose?: () => void;
    onSubmit?: () => void;
}

const input = 'h-11 w-full rounded-xl border border-neutral-200 bg-white px-3 text-base text-neutral-900 outline-none focus:border-brand-500/60';

function Field({ label, hint, children }: { label: string; hint?: string; children: ReactNode }) {
    return (
        <label className="block">
            <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-neutral-500">{label}</span>
            {children}
            {hint && <span className="mt-1 block text-[11px] text-neutral-400">{hint}</span>}
        </label>
    );
}

/** "En faire mon objectif" — a Cadence program pre-filled from the race (then planned by the coach as usual). */
export function MakeObjectiveDialog(p: MakeObjectiveDialogProps) {
    return (
        <BottomSheet open={p.open} onClose={p.onClose} title="En faire mon objectif" action={{ label: 'Créer', onClick: p.onSubmit }}>
            <div className="space-y-4">
                <div className="flex items-center gap-3 rounded-lg bg-brand-50 px-3 py-2.5">
                    <Target size={18} className="shrink-0 text-brand-600" />
                    <div className="text-sm">
                        <p className="font-semibold text-neutral-900">{p.raceName}</p>
                        <p className="text-xs text-neutral-500">{formatRaceDate(p.raceDate)}</p>
                    </div>
                </div>
                <Field label="Épreuve">
                    <div className="grid gap-1.5">
                        {p.events.map((e) => (
                            <button
                                key={e.id}
                                type="button"
                                onClick={() => p.onChange?.({ eventId: e.id })}
                                className={`flex items-center justify-between rounded-lg border px-3 py-2 text-sm transition-colors ${e.id === p.eventId ? 'border-brand-400 bg-brand-50/60 ring-1 ring-brand-200' : 'border-neutral-200 hover:bg-neutral-50'}`}
                            >
                                <span className="font-medium">{e.name}</span>
                                <span className="text-xs text-neutral-500">
                                    {formatKm(e.distanceMeters)} · {formatGain(e.elevationGainMeters)}
                                </span>
                            </button>
                        ))}
                    </div>
                </Field>
                <div className="grid grid-cols-2 gap-3">
                    <Field label="Priorité" hint="A = l'objectif de la saison">
                        <div className="flex rounded-lg bg-neutral-100 p-0.5">
                            {(['A', 'B', 'C'] as const).map((k) => (
                                <button
                                    key={k}
                                    type="button"
                                    onClick={() => p.onChange?.({ priority: k })}
                                    className={`flex-1 rounded-md py-1.5 text-sm font-semibold ${p.priority === k ? 'bg-white text-brand-700 shadow-sm' : 'text-neutral-500'}`}
                                >
                                    {k}
                                </button>
                            ))}
                        </div>
                    </Field>
                    <Field label="Chrono visé" hint="facultatif · h:mm:ss">
                        <input className={input} value={p.goalTime} placeholder="2:30:00" onChange={(e) => p.onChange?.({ goalTime: e.target.value })} />
                    </Field>
                </div>
                <Field label="Début de la préparation">
                    <input type="date" className={input} value={p.startDate} onChange={(e) => p.onChange?.({ startDate: e.target.value })} />
                </Field>
                <p className="flex items-start gap-2 text-xs text-neutral-500">
                    <CalendarRange size={14} className="mt-0.5 shrink-0 text-neutral-400" />
                    <span>
                        Programme de <b className="text-neutral-700">{p.weeks} semaines</b> jusqu'à la course.{' '}
                        <Sparkles size={12} className="inline text-brand-500" /> Le coach génère ensuite les cycles comme d'habitude.
                    </span>
                </p>
            </div>
        </BottomSheet>
    );
}
