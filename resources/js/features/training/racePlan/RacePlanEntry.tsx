import { ChevronRight, Flag, Gauge } from 'lucide-react';
import { clock } from '../objectives';
import { type RealisticTime, verdict } from './domain';

export interface RacePlanSummary {
    programId?: string;
    label: string;
    daysLeft: number | null;
    targetSeconds: number;
    realistic: Pick<RealisticTime, 'lowSeconds' | 'highSeconds'> | null;
}

const VERDICT = { IN_RANGE: 'réaliste', AMBITIOUS: 'ambitieux', CAUTIOUS: 'prudent', UNKNOWN: '' } as const;

/**
 * The ways into the race plan. `home`: the countdown card on Accueil as the
 * race nears; `program`: a row in the program's Objectifs tab; `race`: the
 * button on the race's Trailfinder page. Pure.
 */
export function RacePlanEntry({ plan, variant, onOpen }: { plan: RacePlanSummary; variant: 'home' | 'program' | 'race'; onOpen: () => void }) {
    const v = verdict(plan.targetSeconds, plan.realistic);
    if (variant === 'race') {
        return (
            <button
                onClick={onOpen}
                className="flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-brand-500 px-4 py-3 text-[15px] font-bold text-white shadow-sm shadow-brand-500/30"
            >
                <Flag size={16} /> Mon plan de course · {clock(plan.targetSeconds)}
            </button>
        );
    }
    if (variant === 'program') {
        return (
            <button onClick={onOpen} className="flex w-full cursor-pointer items-center gap-3 rounded-2xl bg-white px-4 py-3 text-left ring-1 ring-neutral-200">
                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                    <Flag size={18} />
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block text-[15px] font-bold text-neutral-900">Plan de course</span>
                    <span className="block truncate text-xs text-neutral-500">{clock(plan.targetSeconds)} · allures km par km, nutrition, Jour J</span>
                </span>
                <ChevronRight size={18} className="text-neutral-300" />
            </button>
        );
    }
    return (
        <button
            onClick={onOpen}
            className="w-full cursor-pointer overflow-hidden rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 p-4 text-left text-white shadow-lg shadow-brand-500/20"
        >
            <div className="flex items-start justify-between">
                <div>
                    <p className="text-xs font-semibold uppercase tracking-wide text-white/70">Prochaine course</p>
                    <p className="mt-0.5 text-lg font-bold leading-tight">{plan.label}</p>
                </div>
                <p className="text-right">
                    <span className="block text-3xl font-black leading-none">{plan.daysLeft === 0 ? 'Jour J' : `J-${plan.daysLeft}`}</span>
                </p>
            </div>
            <div className="mt-3 flex items-center justify-between rounded-xl bg-white/15 px-3 py-2 text-sm">
                <span>
                    Objectif <b className="tabular-nums">{clock(plan.targetSeconds)}</b>
                </span>
                {plan.realistic && (
                    <span className="flex items-center gap-1 text-white/90">
                        <Gauge size={14} /> {clock(plan.realistic.lowSeconds)}–{clock(plan.realistic.highSeconds)} · {VERDICT[v]}
                    </span>
                )}
            </div>
            <p className="mt-2 flex items-center justify-end gap-0.5 text-xs font-semibold text-white/80">
                Voir le plan de course <ChevronRight size={14} />
            </p>
        </button>
    );
}
