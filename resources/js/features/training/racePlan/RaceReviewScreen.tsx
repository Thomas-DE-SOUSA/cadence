import { ChevronLeft, Lightbulb, Trophy } from 'lucide-react';
import { clock } from '../objectives';
import { signedPace } from './domain';
import type { Review } from './insights';

/**
 * After the race: planned against actual — finish time, the two pace lines,
 * kilometre by kilometre with the gap, and the lessons for the next one. Pure.
 */
export function RaceReviewScreen({ label, review, onBack }: { label: string; review: Review; onBack: () => void }) {
    const gap = review.actualSeconds - review.plannedSeconds;
    const W = 320;
    const H = 110;
    const all = review.rows.flatMap((r) => [r.planned, r.actual]);
    const [fast, slow] = [Math.min(...all) - 5, Math.max(...all) + 5];
    const x = (i: number) => 8 + (i / Math.max(review.rows.length - 1, 1)) * (W - 16);
    const y = (p: number) => 8 + ((p - fast) / (slow - fast)) * (H - 16);
    const line = (key: 'planned' | 'actual') => review.rows.map((r, i) => `${i ? 'L' : 'M'} ${x(i)} ${y(r[key])}`).join(' ');

    return (
        <div className="h-full overflow-y-auto bg-neutral-100 dark:bg-neutral-50">
            <div className="mx-auto max-w-lg space-y-3 px-4 pb-8 pt-3">
                <button onClick={onBack} className="-ml-1 flex items-center gap-0.5 text-sm font-semibold text-neutral-500">
                    <ChevronLeft size={18} /> Programme
                </button>

                <section className="rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 p-4 text-white">
                    <p className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-white/80">
                        <Trophy size={13} /> Bilan · {label}
                    </p>
                    <div className="mt-3 flex items-end justify-between">
                        <div>
                            <p className="text-4xl font-black tabular-nums leading-none">{clock(review.actualSeconds)}</p>
                            <p className="mt-1 text-xs text-white/80">prévu {clock(review.plannedSeconds)}</p>
                        </div>
                        <p className={`rounded-full px-3 py-1 text-sm font-bold ${gap <= 0 ? 'bg-white text-brand-700' : 'bg-white/20'}`}>
                            {gap <= 0 ? '−' : '+'}
                            {clock(Math.abs(gap))}
                        </p>
                    </div>
                </section>

                <section className="rounded-2xl bg-white p-4 ring-1 ring-neutral-200">
                    <div className="flex items-center gap-4 text-xs font-semibold">
                        <span className="flex items-center gap-1.5 text-neutral-500">
                            <span className="h-0.5 w-4 border-t-2 border-dashed border-neutral-400" /> Prévu
                        </span>
                        <span className="flex items-center gap-1.5 text-brand-600">
                            <span className="h-0.5 w-4 bg-brand-500" /> Réel
                        </span>
                        <span className="ml-auto text-neutral-400">haut = plus rapide</span>
                    </div>
                    <svg viewBox={`0 0 ${W} ${H}`} className="mt-2 block w-full" style={{ height: H }}>
                        <path d={line('planned')} className="fill-none stroke-neutral-400" strokeWidth={1.5} strokeDasharray="4 3" />
                        <path d={line('actual')} className="fill-none stroke-brand-500" strokeWidth={2.5} />
                    </svg>
                </section>

                {review.lessons.length > 0 && (
                    <section className="rounded-2xl bg-violet-50/70 p-4">
                        <p className="flex items-center gap-1.5 text-sm font-bold text-neutral-800">
                            <Lightbulb size={16} className="text-violet-500" /> Ce que ça t'apprend
                        </p>
                        <ul className="mt-2 space-y-1.5 text-sm text-neutral-700">
                            {review.lessons.map((l) => (
                                <li key={l}>• {l}</li>
                            ))}
                        </ul>
                    </section>
                )}

                <section className="overflow-hidden rounded-2xl bg-white ring-1 ring-neutral-200">
                    <div className="grid grid-cols-[3rem_1fr_1fr_4rem] gap-2 border-b border-neutral-100 px-4 py-2 text-[11px] font-semibold text-neutral-400">
                        <span />
                        <span>Prévu</span>
                        <span>Réel</span>
                        <span className="text-right">Écart</span>
                    </div>
                    {review.rows.map((r) => (
                        <div
                            key={r.fromMeters}
                            className="grid grid-cols-[3rem_1fr_1fr_4rem] items-center gap-2 border-b border-neutral-50 px-4 py-2 text-sm tabular-nums"
                        >
                            <span className="text-xs font-semibold text-neutral-500">km {Math.ceil(r.toMeters / 1000)}</span>
                            <span className="text-neutral-500">{clock(r.planned)}</span>
                            <span className="font-bold text-neutral-900">
                                {clock(r.actual)}
                                {r.heartRate && <span className="ml-1 text-[10px] font-normal text-neutral-400">{r.heartRate} bpm</span>}
                            </span>
                            <span
                                className={`justify-self-end rounded-full px-2 py-0.5 text-xs font-bold ${Math.abs(r.delta) < 5 ? 'bg-neutral-100 text-neutral-500' : r.delta < 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'}`}
                            >
                                {signedPace(r.delta)}
                            </span>
                        </div>
                    ))}
                </section>
            </div>
        </div>
    );
}
