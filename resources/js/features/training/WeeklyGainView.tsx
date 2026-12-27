import { TrendingUp } from 'lucide-react';
import { Section } from '@/components/ui/Section';

export interface GainWeek {
    weekStart: string;
    target: number;
    done: number;
}

const short = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' });

/** "D+ par semaine": the D+ run each week of the preparation next to the plan's ramp to the peak. */
export function WeeklyGainView({ weeks, currentWeek }: { weeks: GainWeek[]; currentWeek: string }) {
    if (weeks.length === 0) return null;
    const max = Math.max(1, ...weeks.map((w) => Math.max(w.target, w.done)));
    const current = weeks.find((w) => w.weekStart === currentWeek) ?? null;
    const peak = Math.max(...weeks.map((w) => w.target));

    return (
        <Section title="D+ par semaine" icon={TrendingUp}>
            <p className="text-sm text-neutral-600">
                {current ? (
                    <>
                        Cette semaine : <b>{current.done} m</b> sur <b>{current.target} m</b> visés
                        {current.done >= current.target ? ' — objectif atteint.' : ` — encore ${current.target - current.done} m.`}
                    </>
                ) : (
                    <>Montée progressive jusqu'à {peak} m par semaine, puis affûtage avant la course.</>
                )}
            </p>
            <div className="mt-4 flex h-32 items-end gap-1" role="img" aria-label="D+ couru et visé par semaine">
                {weeks.map((w) => {
                    const future = w.weekStart > currentWeek;
                    const isCurrent = w.weekStart === currentWeek;
                    const reached = w.done >= w.target;
                    return (
                        <div
                            key={w.weekStart}
                            className="relative flex h-full flex-1 items-end"
                            title={`Semaine du ${short(w.weekStart)} : ${future ? '' : `${w.done} m couru, `}${w.target} m visés`}
                        >
                            {/* The plan's target for the week. */}
                            <div
                                className={`absolute inset-x-0 rounded-t-sm border border-dashed ${isCurrent ? 'border-brand-500' : 'border-neutral-300'}`}
                                style={{ bottom: 0, height: `${(w.target / max) * 100}%` }}
                            />
                            {!future && (
                                <div
                                    className={`relative w-full rounded-t-sm ${reached ? 'bg-brand-500' : 'bg-brand-500/45'} ${isCurrent ? 'ring-2 ring-brand-500/40' : ''}`}
                                    style={{ height: `${(w.done / max) * 100}%` }}
                                />
                            )}
                        </div>
                    );
                })}
            </div>
            <div className="mt-1 flex justify-between text-[11px] text-neutral-500">
                <span>{short(weeks[0].weekStart)}</span>
                <span>semaine de la course</span>
            </div>
            <div className="mt-2 flex gap-4 text-[11px] text-neutral-500">
                <span className="flex items-center gap-1">
                    <span className="inline-block h-2.5 w-2.5 rounded-sm bg-brand-500" /> couru
                </span>
                <span className="flex items-center gap-1">
                    <span className="inline-block h-2.5 w-2.5 rounded-sm border border-dashed border-neutral-400" /> visé
                </span>
            </div>
        </Section>
    );
}
