import { ChevronLeft, Download, Printer, Smartphone, Watch, Zap } from 'lucide-react';
import { useState } from 'react';
import { BottomSheet } from '@/components/ui/BottomSheet';
import { clock } from '../objectives';
import type { Marker, PaceSlice } from './domain';
import { drawWallpaper, drawWristband, printWristband, shareOrDownload } from './exportImage';
import { clockOfDay } from './insights';

export interface RaceDayData {
    label: string;
    targetSeconds: number;
    startTime: string | null;
    /** The plan by sections (named). */
    sections: PaceSlice[];
    /** The plan km by km, for the wristband. */
    kilometres: PaceSlice[];
    gels: Marker[];
    /** Three rules to remember, e.g. "Départ retenu jusqu'au km 4". */
    cues: string[];
}

/**
 * "Jour J": the plan for the start line — big, high-contrast, readable while
 * running; exports to a lock-screen wallpaper (usable without network) or a
 * printed pace wristband.
 */
export function RaceDayScreen({
    data,
    onBack,
    initialExport = null,
}: {
    data: RaceDayData;
    onBack: () => void;
    initialExport?: 'wallpaper' | 'wristband' | null;
}) {
    const [exportSheet, setExport] = useState(initialExport);
    const at = (s: number) => (data.startTime ? clockOfDay(data.startTime, s) : null);
    return (
        <div className="h-full overflow-y-auto bg-neutral-950 text-white">
            <div className="mx-auto max-w-lg space-y-4 px-4 pb-10 pt-3">
                <div className="flex items-center justify-between">
                    <button onClick={onBack} className="-ml-1 flex items-center gap-0.5 text-sm font-semibold text-white/60">
                        <ChevronLeft size={18} /> Plan
                    </button>
                    <span className="text-[11px] font-semibold text-white/40">Pas de réseau au départ ? Enregistre le fond d'écran.</span>
                </div>

                <header className="text-center">
                    <p className="text-xs font-semibold uppercase tracking-widest text-white/50">{data.label}</p>
                    <p className="mt-1 text-6xl font-black tabular-nums tracking-tight">{clock(data.targetSeconds)}</p>
                    {data.startTime && (
                        <p className="mt-1 text-sm text-white/60">
                            Départ {data.startTime.replace(':', 'h')} · arrivée vers {at(data.targetSeconds)}
                        </p>
                    )}
                </header>

                <ol className="space-y-2">
                    {data.cues.map((c, i) => (
                        <li key={c} className="flex items-center gap-3 rounded-2xl bg-white/5 px-4 py-3 text-[15px] font-semibold">
                            <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-500 text-sm font-black">{i + 1}</span>
                            {c}
                        </li>
                    ))}
                </ol>

                <section className="overflow-hidden rounded-2xl bg-white/5">
                    {data.sections.map((s) => {
                        const gels = data.gels.filter((g) => g.atMeters > s.fromMeters && g.atMeters <= s.toMeters);
                        return (
                            <div key={s.fromMeters} className="flex items-center gap-3 border-b border-white/5 px-4 py-3 last:border-0">
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-sm font-bold">{s.name}</p>
                                    <p className="text-xs text-white/50">
                                        {(s.fromMeters / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })}–
                                        {(s.toMeters / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} km · {clock(s.paceSecondsPerKm)}/km
                                        {gels.length > 0 && (
                                            <span className="ml-1 inline-flex items-center gap-0.5 text-amber-300">
                                                <Zap size={11} /> {gels.length > 1 ? `${gels.length} gels` : 'gel'}
                                            </span>
                                        )}
                                    </p>
                                </div>
                                <div className="text-right">
                                    <p className="text-2xl font-black tabular-nums leading-none">{clock(s.elapsedSeconds)}</p>
                                    {at(s.elapsedSeconds) && <p className="mt-0.5 text-[11px] text-white/50">{at(s.elapsedSeconds)}</p>}
                                </div>
                            </div>
                        );
                    })}
                </section>

                <div className="grid grid-cols-2 gap-2">
                    <button
                        onClick={() => setExport('wallpaper')}
                        className="flex flex-col items-center gap-1 rounded-2xl bg-white/10 py-3 text-sm font-semibold"
                    >
                        <Smartphone size={20} /> Fond d'écran
                    </button>
                    <button
                        onClick={() => setExport('wristband')}
                        className="flex flex-col items-center gap-1 rounded-2xl bg-white/10 py-3 text-sm font-semibold"
                    >
                        <Watch size={20} /> Bracelet d'allure
                    </button>
                </div>
            </div>

            <BottomSheet open={exportSheet === 'wallpaper'} title="Fond d'écran" onClose={() => setExport(null)}>
                <Wallpaper data={data} />
                <ExportButtons onSave={() => shareOrDownload(drawWallpaper(data), 'plan-de-course.png')} />
            </BottomSheet>
            <BottomSheet open={exportSheet === 'wristband'} title="Bracelet d'allure" onClose={() => setExport(null)}>
                <Wristband data={data} />
                <ExportButtons onSave={() => shareOrDownload(drawWristband(data), 'bracelet-allure.png')} onPrint={() => printWristband(data)} />
            </BottomSheet>
        </div>
    );
}

/** Lock-screen image: target, sections' clock, gels — what a glance at the phone needs. */
function Wallpaper({ data }: { data: RaceDayData }) {
    return (
        <div className="mx-auto flex aspect-[9/19.5] w-48 flex-col rounded-[1.75rem] bg-gradient-to-b from-neutral-900 to-brand-900 p-3 text-white shadow-xl ring-4 ring-neutral-800">
            <p className="mt-10 text-center text-[9px] uppercase tracking-widest text-white/50">{data.label}</p>
            <p className="text-center text-3xl font-black tabular-nums">{clock(data.targetSeconds)}</p>
            <div className="mt-3 space-y-1">
                {data.sections.map((s) => (
                    <div key={s.fromMeters} className="flex justify-between text-[9px]">
                        <span className="truncate pr-2 text-white/70">{s.name}</span>
                        <span className="font-bold tabular-nums">{clock(s.elapsedSeconds)}</span>
                    </div>
                ))}
            </div>
            <p className="mt-auto text-center text-[9px] text-amber-300">⚡ {data.gels.map((g) => `km ${Math.round(g.atMeters / 1000)}`).join(' · ')}</p>
        </div>
    );
}

/** Printed band to wear on the wrist: km and clock, two columns. */
function Wristband({ data }: { data: RaceDayData }) {
    const half = Math.ceil(data.kilometres.length / 2);
    const cols = [data.kilometres.slice(0, half), data.kilometres.slice(half)];
    return (
        <div className="mx-auto w-full max-w-xs rounded-lg border-2 border-dashed border-neutral-300 bg-white p-2">
            <p className="text-center text-[10px] font-bold uppercase tracking-wide text-neutral-500">
                {data.label} · {clock(data.targetSeconds)}
            </p>
            <div className="mt-1 grid grid-cols-2 gap-x-3">
                {cols.map((col, i) => (
                    <div key={i}>
                        {col.map((k) => {
                            const gel = data.gels.some((g) => g.atMeters > k.fromMeters && g.atMeters <= k.toMeters);
                            return (
                                <div key={k.fromMeters} className="flex justify-between border-b border-neutral-100 py-0.5 text-[11px] tabular-nums">
                                    <span className="font-semibold text-neutral-500">
                                        {Math.ceil(k.toMeters / 1000)}
                                        {gel && <span className="text-amber-500"> ⚡</span>}
                                    </span>
                                    <span className="font-bold text-neutral-900">{clock(k.elapsedSeconds)}</span>
                                </div>
                            );
                        })}
                    </div>
                ))}
            </div>
        </div>
    );
}

function ExportButtons({ onSave, onPrint }: { onSave: () => void; onPrint?: () => void }) {
    return (
        <div className="mt-4 flex gap-2">
            {onPrint && (
                <button
                    onClick={onPrint}
                    className="flex flex-1 items-center justify-center gap-1.5 rounded-xl py-3 text-[15px] font-semibold text-neutral-700 ring-1 ring-neutral-200"
                >
                    <Printer size={16} /> Imprimer
                </button>
            )}
            <button onClick={onSave} className="flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-brand-500 py-3 text-[15px] font-bold text-white">
                <Download size={16} /> Enregistrer l'image
            </button>
        </div>
    );
}
