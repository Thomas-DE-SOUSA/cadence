import { CircleAlert, Link2, LoaderCircle, Sparkles } from 'lucide-react';
import { BottomSheet } from '@/components/ui/BottomSheet';
import { RaceKindBadge } from '../components/Badges';
import { formatGain, formatKm, formatRaceDate } from '../domain/format';
import type { ExtractedRace } from '../domain/types';

export interface AddByUrlDialogProps {
    open: boolean;
    url: string;
    state: 'idle' | 'analysing' | 'done' | 'failed';
    result: ExtractedRace | null;
    /** Why the page could not be read (state "failed"). */
    error?: string;
    adding?: boolean;
    onUrlChange?: (url: string) => void;
    onAnalyse?: () => void;
    onClose?: () => void;
    onSubmit?: () => void;
}

const CONFIDENCE = {
    HIGH: 'Fiable',
    MEDIUM: 'À vérifier',
    LOW: 'Peu fiable',
} as const;

/** "Ajouter par URL" — paste an organizer page, the AI extracts the race, I validate. */
export function AddByUrlDialog(p: AddByUrlDialogProps) {
    const r = p.result;
    return (
        <BottomSheet
            open={p.open}
            onClose={p.onClose}
            title="Ajouter une course"
            action={{ label: p.adding ? 'Ajout…' : r?.duplicateOf ? 'Fusionner' : 'Ajouter', onClick: p.onSubmit, disabled: p.state !== 'done' || p.adding }}
        >
            <div className="space-y-4">
                <div className="flex gap-2">
                    <div className="relative flex-1">
                        <Link2 size={15} className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-neutral-400" />
                        <input
                            value={p.url}
                            onChange={(e) => p.onUrlChange?.(e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && p.url && p.onAnalyse?.()}
                            type="url"
                            inputMode="url"
                            placeholder="https://site-de-la-course.fr"
                            className="h-11 w-full rounded-xl border border-neutral-200 bg-white pl-8 pr-3 text-sm outline-none focus:border-brand-500/60"
                        />
                    </div>
                    <button
                        onClick={p.onAnalyse}
                        disabled={!p.url || p.state === 'analysing'}
                        className="inline-flex h-11 items-center gap-1.5 rounded-xl bg-neutral-900 px-3 text-sm font-semibold text-white hover:bg-neutral-700 disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        {p.state === 'analysing' ? <LoaderCircle size={15} className="animate-spin" /> : <Sparkles size={15} />} Analyser
                    </button>
                </div>

                {p.state === 'idle' && (
                    <p className="text-xs text-neutral-500">
                        Colle la page de la course (site de l'organisateur ou d'inscription). L'IA en extrait la date, le lieu et les épreuves ; tu vérifies
                        avant d'ajouter. Les sites qui refusent la lecture automatique (robots.txt) ne sont pas lus.
                    </p>
                )}
                {p.state === 'analysing' && <p className="text-sm text-neutral-500">Lecture de la page et extraction en cours…</p>}
                {p.state === 'failed' && (
                    <p className="flex items-center gap-2 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">
                        <CircleAlert size={15} className="shrink-0" /> {p.error ?? 'Impossible de lire une course sur cette page.'}
                    </p>
                )}

                {p.state === 'done' && r && (
                    <div className="space-y-3 rounded-xl border border-neutral-200 p-3">
                        <div className="flex items-start justify-between gap-2">
                            <div>
                                <p className="font-semibold text-neutral-900">{r.name}</p>
                                <p className="text-xs text-neutral-500">
                                    {formatRaceDate(r.date)} · {r.city} ({r.department})
                                </p>
                            </div>
                            <span
                                className={`rounded-md border px-2 py-0.5 text-xs font-medium ${r.confidence === 'HIGH' ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-amber-200 bg-amber-50 text-amber-700'}`}
                            >
                                {CONFIDENCE[r.confidence]}
                            </span>
                        </div>
                        <ul className="divide-y divide-neutral-100 text-sm">
                            {r.events.map((e) => (
                                <li key={e.id} className="flex items-center gap-2 py-1.5">
                                    <RaceKindBadge kind={e.kind} />
                                    <span className="flex-1 font-medium">{e.name}</span>
                                    <span className="text-xs text-neutral-500">
                                        {formatKm(e.distanceMeters)} · {formatGain(e.elevationGainMeters)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <p className="text-xs text-neutral-500">Tu pourras corriger la fiche et ajouter le tracé GPX une fois la course ajoutée.</p>
                        {r.duplicateOf && (
                            <p className="flex items-start gap-2 rounded-lg bg-sky-50 px-3 py-2 text-xs text-sky-700">
                                <CircleAlert size={13} className="mt-0.5 shrink-0" />
                                Déjà au catalogue : « {r.duplicateOf.name} » du {new Date(r.duplicateOf.date).toLocaleDateString('fr-FR')}. Les infos seront
                                fusionnées.
                            </p>
                        )}
                    </div>
                )}
            </div>
        </BottomSheet>
    );
}
