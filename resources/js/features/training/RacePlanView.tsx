import { Flag, Mountain, Timer } from 'lucide-react';
import { useState } from 'react';
import { clock } from './objectives';

export interface PaceSlice {
    fromMeters: number;
    toMeters: number;
    paceSecondsPerKm: number;
    elapsedSeconds: number;
    gainMeters: number;
    lossMeters: number;
    note: string;
}

export interface RacePlan {
    label: string;
    distanceMeters: number;
    targetSeconds: number;
    profiled: boolean;
    kilometres: PaceSlice[];
}

const km = (m: number) => (m / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 1 });

/** Groups kilometres into longer slices (5 km…), paces weighted by distance. */
function group(slices: PaceSlice[], size: number): PaceSlice[] {
    const out: PaceSlice[] = [];
    for (const s of slices) {
        const last = out[out.length - 1];
        if (last && Math.floor(last.fromMeters / size) === Math.floor(s.fromMeters / size)) {
            const a = (last.toMeters - last.fromMeters) / 1000;
            const b = (s.toMeters - s.fromMeters) / 1000;
            last.paceSecondsPerKm = (last.paceSecondsPerKm * a + s.paceSecondsPerKm * b) / (a + b);
            last.toMeters = s.toMeters;
            last.elapsedSeconds = s.elapsedSeconds;
            last.gainMeters += s.gainMeters;
            last.lossMeters += s.lossMeters;
        } else {
            out.push({ ...s });
        }
    }
    // A slice's advice follows its overall slope, not its first kilometre's.
    return out.map((g) => {
        const grade = ((g.gainMeters - g.lossMeters) / (g.toMeters - g.fromMeters)) * 100;
        const note = grade >= 2 ? "Montée : garder l'effort, pas l'allure" : grade <= -2 ? 'Descente : se laisser aller' : '';
        return {
            ...g,
            note: note || (g.fromMeters === 0 ? 'Départ retenu' : g.toMeters === slices[slices.length - 1].toMeters ? 'Finir plus vite si tout va bien' : ''),
        };
    });
}

/** "Plan de course": pace and clock km by km or by 5 km slices for the race-time objective. Pure. */
export function RacePlanView({ plan }: { plan: RacePlan }) {
    const [by, setBy] = useState<1000 | 5000>(1000);
    const rows = by === 1000 ? plan.kilometres : group(plan.kilometres, by);
    const paces = rows.map((r) => r.paceSecondsPerKm);
    const [fast, slow] = [Math.min(...paces), Math.max(...paces)];
    const average = plan.targetSeconds / (plan.distanceMeters / 1000);

    return (
        <section className="overflow-hidden rounded-2xl border border-neutral-200 bg-white">
            <header className="bg-gradient-to-br from-brand-500 to-brand-600 px-4 py-4 text-white">
                <p className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-white/80">
                    <Flag size={13} /> Plan de course · {plan.label}
                </p>
                <div className="mt-2 flex items-end justify-between gap-3">
                    <div>
                        <p className="text-3xl font-bold tabular-nums leading-none">{clock(plan.targetSeconds)}</p>
                        <p className="mt-1 text-xs text-white/80">{km(plan.distanceMeters)} km</p>
                    </div>
                    <div className="text-right">
                        <p className="text-xl font-bold tabular-nums leading-none">{clock(average)}/km</p>
                        <p className="mt-1 text-xs text-white/80">allure moyenne</p>
                    </div>
                </div>
            </header>

            <div className="flex items-center justify-between gap-2 border-b border-neutral-100 px-4 py-2.5">
                <p className="text-xs text-neutral-500">{plan.profiled ? 'Ajusté au profil du parcours (GPX)' : 'Effort régulier, sans profil du parcours'}</p>
                <div className="flex rounded-full bg-neutral-100 p-0.5 text-xs font-semibold">
                    {([1000, 5000] as const).map((size) => (
                        <button
                            key={size}
                            onClick={() => setBy(size)}
                            className={`cursor-pointer rounded-full px-3 py-1 ${by === size ? 'bg-white text-neutral-900 shadow-sm' : 'text-neutral-500'}`}
                        >
                            {size === 1000 ? 'Par km' : 'Par 5 km'}
                        </button>
                    ))}
                </div>
            </div>

            <ol className="max-h-[28rem] divide-y divide-neutral-100 overflow-y-auto">
                {rows.map((r) => {
                    const width = slow === fast ? 60 : 35 + ((slow - r.paceSecondsPerKm) / (slow - fast)) * 65;
                    return (
                        <li key={r.fromMeters} className="grid grid-cols-[4.5rem_1fr_4rem] items-center gap-3 px-4 py-2">
                            <span className="text-xs font-semibold tabular-nums text-neutral-500">
                                {by === 1000 ? `km ${Math.ceil(r.toMeters / 1000)}` : `${km(r.fromMeters)}–${km(r.toMeters)}`}
                            </span>
                            <div className="min-w-0">
                                <div className="flex items-center gap-2">
                                    <span className="w-12 text-sm font-bold tabular-nums text-neutral-900">{clock(r.paceSecondsPerKm)}</span>
                                    <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-neutral-100">
                                        <span className="block h-full rounded-full bg-brand-400" style={{ width: `${width}%` }} />
                                    </span>
                                </div>
                                {(r.note || r.gainMeters + r.lossMeters > 0) && (
                                    <p className="mt-0.5 flex items-center gap-1.5 truncate text-[11px] text-neutral-400">
                                        {r.gainMeters + r.lossMeters > 0 && (
                                            <span className="inline-flex items-center gap-0.5">
                                                <Mountain size={10} /> +{r.gainMeters}/−{r.lossMeters} m
                                            </span>
                                        )}
                                        {r.note}
                                    </p>
                                )}
                            </div>
                            <span className="inline-flex items-center justify-end gap-1 text-xs tabular-nums text-neutral-600">
                                <Timer size={11} className="text-neutral-300" />
                                {clock(r.elapsedSeconds)}
                            </span>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}
