import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { ArrowLeft, CheckCircle2, LayoutGrid, Settings2, Target } from 'lucide-react';
import { ObjectivesEditor } from '@/features/training/ObjectivesEditor';
import { type ObjectiveRow, toPayload } from '@/features/training/objectives';
import { AppLayout } from '@/layouts/AppLayout';
import { Section } from '@/components/ui/Section';

interface PlanPhase {
    name: string;
    focus: string;
    weeks: number;
}

interface Plan {
    key: string;
    name: string;
    summary: string;
    goal: string;
    targetRaceName: string;
    daysPerWeek: number;
    totalWeeks: number;
    phases: PlanPhase[];
}

const inputClass = 'w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-neutral-900 outline-none focus:border-brand-500/60';

function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <label className="block">
            <span className="mb-1 block text-xs uppercase tracking-wide text-neutral-500">{label}</span>
            {children}
        </label>
    );
}

export default function ProgramForm({ plans = [] }: { plans?: Plan[] }) {
    const form = useForm({
        plan_key: '',
        name: '',
        goal: '',
        target_race_name: '',
        target_race_date: '',
        start_date: '',
        end_date: '',
        priority: 'A',
        objectives: [] as ObjectiveRow[],
    });

    function choosePlan(plan: Plan) {
        form.setData((data) => ({
            ...data,
            plan_key: plan.key,
            name: data.name || `Prépa ${plan.targetRaceName}`,
            goal: plan.goal,
            target_race_name: plan.targetRaceName,
        }));
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        form.transform((d) => ({
            plan_key: d.plan_key || null,
            name: d.name,
            goal: d.goal,
            target_race_name: d.target_race_name,
            target_race_date: d.target_race_date ? new Date(d.target_race_date).toISOString() : null,
            start_date: d.start_date ? new Date(d.start_date).toISOString() : '',
            end_date: d.end_date ? new Date(d.end_date).toISOString() : null,
            priority: d.priority,
            objectives: toPayload(d.objectives),
        }));
        form.post('/program');
    }

    const errors = Object.values(form.errors);

    return (
        <>
            <Head title="Nouveau programme" />
            <Link href="/program" className="mb-4 inline-flex items-center gap-1 text-sm text-neutral-500 transition-colors hover:text-neutral-900">
                <ArrowLeft size={16} /> Programmes
            </Link>
            <h1 className="mb-6 text-xl font-bold tracking-tight">Nouveau programme</h1>

            {errors.length > 0 && (
                <ul className="mb-4 rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-600">
                    {errors.map((m) => (
                        <li key={m}>{m}</li>
                    ))}
                </ul>
            )}

            <form onSubmit={submit} className="space-y-6">
                {plans.length > 0 && (
                    <Section title="Choisis un plan tout fait" icon={LayoutGrid}>
                        <p className="-mt-1 mb-4 text-sm text-neutral-500">
                            Le premier cycle arrive déjà détaillé (séances, allures, km). Tu débloqueras les cycles suivants au fur et à mesure.
                        </p>
                        <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                            {plans.map((plan) => {
                                const selected = form.data.plan_key === plan.key;
                                return (
                                    <button
                                        type="button"
                                        key={plan.key}
                                        onClick={() => choosePlan(plan)}
                                        className={`cursor-pointer rounded-xl border p-4 text-left transition-colors ${
                                            selected ? 'border-brand-500/70 bg-brand-500/10' : 'border-neutral-200 bg-white hover:border-neutral-300'
                                        }`}
                                    >
                                        <div className="mb-1 flex items-center justify-between">
                                            <span className="font-semibold text-neutral-900">{plan.name}</span>
                                            {selected && <CheckCircle2 size={16} className="text-brand-500" />}
                                        </div>
                                        <p className="mb-3 text-xs leading-relaxed text-neutral-500">{plan.summary}</p>
                                        <div className="flex flex-wrap gap-1.5">
                                            <span className="rounded bg-neutral-100 px-1.5 py-0.5 text-[11px] text-neutral-700">{plan.totalWeeks} sem.</span>
                                            <span className="rounded bg-neutral-100 px-1.5 py-0.5 text-[11px] text-neutral-700">{plan.daysPerWeek} j/sem</span>
                                            <span className="rounded bg-neutral-100 px-1.5 py-0.5 text-[11px] text-neutral-700">
                                                {plan.phases.length} cycles
                                            </span>
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                        {form.data.plan_key && (
                            <button type="button" onClick={() => form.setData('plan_key', '')} className="mt-3 text-xs text-neutral-500 hover:text-neutral-700">
                                Repartir d'un programme vide
                            </button>
                        )}
                    </Section>
                )}

                <Section title="Le programme" icon={Settings2}>
                    <div className="space-y-4">
                        <Field label="Nom">
                            <input
                                type="text"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                placeholder="Prépa Odysséa 10K"
                                className={inputClass}
                                required
                            />
                        </Field>
                        <Field label="Objectif (texte libre)">
                            <input
                                type="text"
                                value={form.data.goal}
                                onChange={(e) => form.setData('goal', e.target.value)}
                                placeholder="Passer sous 40 min au 10 km"
                                className={inputClass}
                            />
                        </Field>
                        <div className="grid grid-cols-2 gap-4">
                            <Field label="Course cible">
                                <input
                                    type="text"
                                    value={form.data.target_race_name}
                                    onChange={(e) => form.setData('target_race_name', e.target.value)}
                                    placeholder="Odysséa Paris 10 km"
                                    className={inputClass}
                                />
                            </Field>
                            <Field label="Date de la course">
                                <input
                                    type="date"
                                    value={form.data.target_race_date}
                                    onChange={(e) => form.setData('target_race_date', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                        </div>
                        <div className="grid grid-cols-3 gap-4">
                            <Field label="Début">
                                <input
                                    type="date"
                                    value={form.data.start_date}
                                    onChange={(e) => form.setData('start_date', e.target.value)}
                                    className={inputClass}
                                    required
                                />
                            </Field>
                            <Field label="Fin">
                                <input
                                    type="date"
                                    value={form.data.end_date}
                                    onChange={(e) => form.setData('end_date', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                            <Field label="Priorité">
                                <select value={form.data.priority} onChange={(e) => form.setData('priority', e.target.value)} className={inputClass}>
                                    <option value="A">A</option>
                                    <option value="B">B</option>
                                    <option value="C">C</option>
                                </select>
                            </Field>
                        </div>
                    </div>
                </Section>

                <Section title="Objectifs" icon={Target}>
                    <ObjectivesEditor rows={form.data.objectives} onChange={(rows) => form.setData('objectives', rows)} />
                </Section>

                <button
                    type="submit"
                    disabled={form.processing}
                    className="w-full rounded-lg bg-brand-500 px-4 py-2.5 font-medium text-white transition-colors hover:bg-brand-600 disabled:opacity-50"
                >
                    Créer le programme
                </button>
            </form>
        </>
    );
}

ProgramForm.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
