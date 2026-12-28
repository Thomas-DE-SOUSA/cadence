import { Plus, X } from 'lucide-react';
import { OBJECTIVE_FIELDS, OBJECTIVE_TYPES, type ObjectiveRow } from './objectives';

const input = 'w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm text-neutral-900 outline-none focus:border-brand-500/60';

const FIELDS = {
    distance: { key: 'distance_km', label: 'Distance (km)', placeholder: '26,55', mode: 'decimal' },
    time: { key: 'time', label: 'Temps visé', placeholder: '2:15:00', mode: 'text' },
    pace: { key: 'pace', label: 'Allure (min/km)', placeholder: '5:05', mode: 'text' },
    count: { key: 'count', label: 'Nombre', placeholder: '12', mode: 'numeric' },
} as const;

/** Edits a program's objectives: one card per objective, only the fields its type uses. Pure. */
export function ObjectivesEditor({ rows, onChange }: { rows: ObjectiveRow[]; onChange: (rows: ObjectiveRow[]) => void }) {
    const set = (i: number, patch: Partial<ObjectiveRow>) => onChange(rows.map((r, idx) => (idx === i ? { ...r, ...patch } : r)));

    return (
        <div className="space-y-3">
            {rows.map((o, i) => (
                <div key={i} className="rounded-2xl border border-neutral-200 bg-white p-3">
                    <div className="mb-2 flex items-center gap-2">
                        <select
                            value={o.type}
                            onChange={(e) => set(i, { type: e.target.value })}
                            className={`${input} cursor-pointer`}
                            aria-label="Type d'objectif"
                        >
                            {OBJECTIVE_TYPES.map((t) => (
                                <option key={t.value} value={t.value}>
                                    {t.label} ({t.hint})
                                </option>
                            ))}
                        </select>
                        <button
                            type="button"
                            onClick={() => onChange(rows.filter((_, idx) => idx !== i))}
                            className="flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-full text-neutral-400 hover:bg-red-50 hover:text-red-600"
                            aria-label="Supprimer l'objectif"
                        >
                            <X size={16} />
                        </button>
                    </div>
                    <input
                        type="text"
                        value={o.label}
                        onChange={(e) => set(i, { label: e.target.value })}
                        placeholder="Libellé (ex. 26 km en 2h15)"
                        className={`${input} mb-2`}
                    />
                    <div className="grid grid-cols-2 gap-2">
                        {(OBJECTIVE_FIELDS[o.type] ?? []).map((f) => {
                            const field = FIELDS[f];
                            return (
                                <label key={f} className="block">
                                    <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-neutral-400">{field.label}</span>
                                    <input
                                        type="text"
                                        inputMode={field.mode}
                                        value={o[field.key]}
                                        onChange={(e) => set(i, { [field.key]: e.target.value })}
                                        placeholder={field.placeholder}
                                        className={`${input} tabular-nums`}
                                    />
                                </label>
                            );
                        })}
                    </div>
                </div>
            ))}
            <button
                type="button"
                onClick={() => onChange([...rows, { type: 'RACE_TIME', label: '', distance_km: '', time: '', pace: '', count: '' }])}
                className="inline-flex cursor-pointer items-center gap-1 text-sm font-semibold text-brand-600 hover:text-brand-700"
            >
                <Plus size={15} /> Ajouter un objectif
            </button>
        </div>
    );
}
