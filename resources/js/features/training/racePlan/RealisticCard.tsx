import { Gauge, Sparkles } from 'lucide-react';
import { clock } from '../objectives';
import { type RealisticTime, suggestedTarget, verdict } from './domain';
import { ProgressTrend } from './ProgressTrend';

const COPY = {
    IN_RANGE: { title: 'Ton objectif est réaliste', tone: 'text-emerald-700 bg-emerald-50' },
    AMBITIOUS: { title: 'Objectif ambitieux pour ta forme actuelle', tone: 'text-amber-700 bg-amber-50' },
    CAUTIOUS: { title: 'Tu peux viser plus vite', tone: 'text-sky-700 bg-sky-50' },
} as const;

/**
 * "Réaliste aujourd'hui": the time range the recent runs support on this course,
 * the target placed on it, and a one-tap new target when it falls outside. Pure.
 */
export function RealisticCard({ target, realistic, onApply }: { target: number; realistic: RealisticTime | null; onApply: (seconds: number) => void }) {
    if (!realistic) {
        return (
            <section className="rounded-2xl bg-white p-4 ring-1 ring-neutral-200">
                <p className="flex items-center gap-1.5 text-sm font-bold text-neutral-800">
                    <Gauge size={16} className="text-neutral-400" /> Réaliste aujourd'hui
                </p>
                <p className="mt-1.5 text-sm text-neutral-500">
                    Pas encore assez de sorties récentes pour estimer ton chrono. Enregistre quelques sorties (dont une longue) et l'estimation apparaîtra ici.
                </p>
            </section>
        );
    }

    const v = verdict(target, realistic);
    const copy = COPY[v === 'UNKNOWN' ? 'IN_RANGE' : v];
    // The gauge shows the range with 60 % of its width on either side.
    const span = realistic.highSeconds - realistic.lowSeconds;
    const [from, to] = [realistic.lowSeconds - span * 0.6, realistic.highSeconds + span * 0.6];
    const pos = (s: number) => `${Math.min(100, Math.max(0, ((s - from) / (to - from)) * 100))}%`;
    const suggestion = suggestedTarget(realistic);

    return (
        <section className="rounded-2xl bg-white p-4 ring-1 ring-neutral-200">
            <div className="flex items-baseline justify-between gap-2">
                <p className="flex items-center gap-1.5 text-sm font-bold text-neutral-800">
                    <Gauge size={16} className="text-brand-500" /> Réaliste aujourd'hui
                </p>
                <p className="text-sm font-bold tabular-nums text-neutral-900">
                    {clock(realistic.lowSeconds)} – {clock(realistic.highSeconds)}
                </p>
            </div>

            <div className="relative mb-1 mt-5 h-2 rounded-full bg-neutral-100">
                <span
                    className="absolute inset-y-0 rounded-full bg-brand-200"
                    style={{ left: pos(realistic.lowSeconds), right: `calc(100% - ${pos(realistic.highSeconds)})` }}
                />
                <span className="absolute -top-1.5 h-5 w-1 -translate-x-1/2 rounded-full bg-neutral-900" style={{ left: pos(target) }} />
                <span
                    className="absolute -top-6 -translate-x-1/2 whitespace-nowrap text-[11px] font-bold tabular-nums text-neutral-900"
                    style={{ left: pos(target) }}
                >
                    {clock(target)}
                </span>
            </div>
            <div className="flex justify-between text-[11px] text-neutral-400">
                <span>plus rapide</span>
                <span>plus lent</span>
            </div>

            <p className={`mt-3 rounded-lg px-3 py-2 text-sm font-semibold ${copy.tone}`}>{copy.title}</p>
            {v !== 'IN_RANGE' && (
                <button
                    onClick={() => onApply(suggestion)}
                    className="mt-2 flex w-full items-center justify-center gap-1.5 rounded-xl bg-brand-500 px-4 py-3 text-[15px] font-bold text-white shadow-sm shadow-brand-500/30"
                >
                    <Sparkles size={16} /> Viser {clock(suggestion)}
                </button>
            )}
            <ProgressTrend realistic={realistic} target={target} />
            <p className="mt-3 text-xs leading-relaxed text-neutral-500">D'après {realistic.basis.join(' · ')}, et le dénivelé du parcours.</p>
        </section>
    );
}
