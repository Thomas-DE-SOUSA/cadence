import { ArrowDownRight, ArrowUpRight, Minus } from 'lucide-react';
import { clock } from '../objectives';
import type { KeySession, RealisticTime } from './domain';

const EFFECT = {
    UP: { icon: ArrowUpRight, tone: 'bg-emerald-50 text-emerald-600', label: 'te rapproche' },
    DOWN: { icon: ArrowDownRight, tone: 'bg-amber-50 text-amber-600', label: "t'éloigne" },
    STEADY: { icon: Minus, tone: 'bg-neutral-100 text-neutral-500', label: 'confirme' },
} as const;

/**
 * How the realistic range moved week after week (band, faster = higher) with
 * the target as a dashed line, then the key sessions that moved it. Pure.
 */
export function ProgressTrend({ realistic, target }: { realistic: RealisticTime; target: number }) {
    const h = realistic.history;
    if (h.length < 2) return null;
    const W = 320;
    const H = 96;
    const values = [...h.flatMap((w) => [w.lowSeconds, w.highSeconds]), target];
    const [min, max] = [Math.min(...values) - 120, Math.max(...values) + 120];
    const x = (i: number) => 12 + (i / (h.length - 1)) * (W - 24);
    const y = (s: number) => 8 + ((s - min) / (max - min)) * (H - 24);
    const band = [...h.map((w, i) => `${x(i)},${y(w.lowSeconds)}`), ...[...h].reverse().map((w, i) => `${x(h.length - 1 - i)},${y(w.highSeconds)}`)].join(' ');
    const mid = h.map((w, i) => `${i ? 'L' : 'M'} ${x(i)} ${y((w.lowSeconds + w.highSeconds) / 2)}`).join(' ');
    const first = h[0];
    const last = h[h.length - 1];
    const gained = (first.lowSeconds + first.highSeconds) / 2 - (last.lowSeconds + last.highSeconds) / 2;

    return (
        <div className="mt-4 border-t border-neutral-100 pt-3">
            <div className="flex items-baseline justify-between">
                <p className="text-xs font-bold uppercase tracking-wide text-neutral-400">Évolution</p>
                {Math.abs(gained) >= 30 && (
                    <p className={`text-xs font-bold ${gained > 0 ? 'text-emerald-600' : 'text-amber-600'}`}>
                        {gained > 0 ? '−' : '+'}
                        {clock(Math.abs(gained))} depuis le {first.week}
                    </p>
                )}
            </div>
            <svg viewBox={`0 0 ${W} ${H}`} className="mt-1 block w-full" style={{ height: H }}>
                <polygon points={band} className="fill-brand-100" />
                <path d={mid} className="fill-none stroke-brand-500" strokeWidth={2} />
                <line x1={0} x2={W} y1={y(target)} y2={y(target)} className="stroke-neutral-800" strokeDasharray="4 4" strokeWidth={1} />
                <text x={W - 2} y={y(target) - 4} textAnchor="end" className="fill-neutral-700 text-[10px] font-bold">
                    objectif {clock(target)}
                </text>
                {h.map((w, i) => (
                    <text key={w.week} x={x(i)} y={H - 2} textAnchor="middle" className="fill-neutral-400 text-[9px]">
                        {i === 0 || i === h.length - 1 || i % 2 === 0 ? w.week : ''}
                    </text>
                ))}
            </svg>

            {realistic.keySessions.length > 0 && (
                <ul className="mt-2 space-y-2">
                    {realistic.keySessions.map((s: KeySession) => {
                        const e = EFFECT[s.effect];
                        return (
                            <li key={`${s.date}-${s.title}`} className="flex items-start gap-2.5">
                                <span className={`mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full ${e.tone}`} title={e.label}>
                                    <e.icon size={14} />
                                </span>
                                <span className="min-w-0 text-sm">
                                    <span className="font-semibold text-neutral-800">{s.title}</span>{' '}
                                    <span className="text-xs text-neutral-400">· {s.date}</span>
                                    <span className="block text-xs text-neutral-500">{s.detail}</span>
                                </span>
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}
