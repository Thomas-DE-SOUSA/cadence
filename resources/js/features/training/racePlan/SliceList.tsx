import { ChevronRight, Lock, Mountain } from 'lucide-react';
import { Fragment } from 'react';
import { clock } from '../objectives';
import { type Marker, type PaceSlice, sliceLabel } from './domain';
import { clockOfDay } from './insights';
import { MARKER_ICON } from './PaceProfile';

/**
 * The plan as rows: slice, pace (with a bar, faster = longer), climb, advice,
 * clock time. Markers sit after the slice they fall in. Rows and markers are
 * tappable (km mode) to edit them. Pure.
 */
export function SliceList({
    slices,
    markers,
    editable,
    onSlice,
    onMarker,
    effort,
    startTime = null,
}: {
    slices: PaceSlice[];
    markers: Marker[];
    editable: boolean;
    /** Effort line under the pace: "≈ 5:05 à plat · FC 165–172". */
    effort?: (s: PaceSlice) => string | null;
    startTime?: string | null;
    onSlice: (fromMeters: number) => void;
    onMarker: (m: Marker) => void;
}) {
    const paces = slices.map((r) => r.paceSecondsPerKm);
    const [fast, slow] = [Math.min(...paces), Math.max(...paces)];

    return (
        <ol className="divide-y divide-neutral-100">
            {slices.map((r, i) => {
                const width = slow === fast ? 60 : 35 + ((slow - r.paceSecondsPerKm) / (slow - fast)) * 65;
                const inSlice = markers.filter((m) => m.atMeters > r.fromMeters - (i === 0 ? 1 : 0) && m.atMeters <= r.toMeters);
                return (
                    <Fragment key={r.fromMeters}>
                        <li>
                            <button
                                disabled={!editable}
                                onClick={() => onSlice(r.fromMeters)}
                                className="grid w-full grid-cols-[3.75rem_1fr_3.75rem_0.75rem] items-center gap-2 px-4 py-2.5 text-left enabled:active:bg-neutral-50 disabled:cursor-default"
                            >
                                <span className="text-xs font-semibold tabular-nums text-neutral-500">{sliceLabel(r)}</span>
                                <span className="min-w-0">
                                    {r.name && <span className="mb-0.5 block truncate text-[13px] font-bold text-neutral-800">{r.name}</span>}
                                    <span className="flex items-center gap-2">
                                        <span
                                            className={`flex w-14 items-center gap-1 text-[15px] font-bold tabular-nums ${r.locked ? 'text-amber-600' : 'text-neutral-900'}`}
                                        >
                                            {clock(r.paceSecondsPerKm)}
                                            {r.locked && <Lock size={11} />}
                                        </span>
                                        <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-neutral-100">
                                            <span
                                                className={`block h-full rounded-full ${r.locked ? 'bg-amber-400' : 'bg-brand-400'}`}
                                                style={{ width: `${width}%` }}
                                            />
                                        </span>
                                    </span>
                                    {effort?.(r) && <span className="mt-0.5 block truncate text-[11px] font-medium text-violet-600">{effort(r)}</span>}
                                    {(r.note || r.gainMeters + r.lossMeters > 0) && (
                                        <span className="mt-0.5 flex items-center gap-1.5 truncate text-[11px] text-neutral-400">
                                            {r.gainMeters + r.lossMeters > 0 && (
                                                <span className="inline-flex shrink-0 items-center gap-0.5">
                                                    <Mountain size={10} /> +{r.gainMeters}/−{r.lossMeters} m
                                                </span>
                                            )}
                                            <span className="truncate">{r.note}</span>
                                        </span>
                                    )}
                                </span>
                                <span className="text-right text-xs tabular-nums text-neutral-600">
                                    {clock(r.elapsedSeconds)}
                                    {startTime && <span className="block text-[10px] text-neutral-400">{clockOfDay(startTime, r.elapsedSeconds)}</span>}
                                </span>
                                {editable ? <ChevronRight size={14} className="text-neutral-300" /> : <span />}
                            </button>
                        </li>
                        {inSlice.map((m) => {
                            const Icon = MARKER_ICON[m.kind];
                            return (
                                <li key={m.id}>
                                    <button
                                        onClick={() => onMarker(m)}
                                        className="flex w-full items-center gap-2 bg-neutral-50 px-4 py-2 text-left text-sm text-neutral-700 active:bg-neutral-100"
                                    >
                                        <span className="flex h-6 w-6 items-center justify-center rounded-full bg-white text-neutral-600 ring-1 ring-neutral-200">
                                            <Icon size={12} />
                                        </span>
                                        <span className="font-semibold tabular-nums text-neutral-500">
                                            {(m.atMeters / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} km
                                        </span>
                                        <span className="min-w-0 flex-1 truncate">{m.label}</span>
                                        <ChevronRight size={14} className="text-neutral-300" />
                                    </button>
                                </li>
                            );
                        })}
                    </Fragment>
                );
            })}
        </ol>
    );
}
