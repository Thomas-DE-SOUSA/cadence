import { Droplet, TriangleAlert, Zap } from 'lucide-react';
import { clock } from '../objectives';
import type { Marker, PaceSlice } from './domain';

export const MARKER_ICON = { AID: Droplet, GEL: Zap, WATCH: TriangleAlert } as const;

/**
 * Course profile with the planned pace laid over it: each kilometre is a band
 * whose shade follows its pace (darker = faster), fixed paces are outlined,
 * markers are pins. Tapping a band opens that kilometre. Pure.
 */
export function PaceProfile({
    profile,
    slices,
    markers,
    selected,
    onSelect,
    height = 150,
}: {
    profile: { d: number; e: number }[];
    slices: PaceSlice[];
    markers: Marker[];
    selected?: number | null;
    onSelect?: (fromMeters: number) => void;
    height?: number;
}) {
    const W = 800;
    const H = height;
    const padT = 26;
    const padB = 20;
    const maxD = slices[slices.length - 1]?.toMeters || 1;
    const hasProfile = profile.length > 1;
    const elevs = hasProfile ? profile.map((p) => p.e) : [0, 1];
    const [minE, maxE] = [Math.min(...elevs), Math.max(...elevs)];
    const x = (d: number) => (d / maxD) * W;
    const y = (e: number) => H - padB - ((e - minE) / (maxE - minE || 1)) * (H - padT - padB) * 0.85;
    const paces = slices.map((s) => s.paceSecondsPerKm);
    const [fast, slow] = [Math.min(...paces), Math.max(...paces)];
    const shade = (p: number) => (slow === fast ? 0.55 : 0.25 + ((slow - p) / (slow - fast)) * 0.65);

    const ground = hasProfile
        ? profile
        : [
              { d: 0, e: 0.5 },
              { d: maxD, e: 0.5 },
          ];
    const line = ground.map((p, i) => `${i ? 'L' : 'M'} ${x(p.d * (maxD / (ground[ground.length - 1].d || 1))).toFixed(1)} ${y(p.e).toFixed(1)}`).join(' ');
    const clipId = 'pace-profile-clip';

    return (
        <div className="relative select-none">
            <svg viewBox={`0 0 ${W} ${H}`} preserveAspectRatio="none" className="block w-full" style={{ height }}>
                <defs>
                    <clipPath id={clipId}>
                        <path d={`${line} L ${W} ${H - padB} L 0 ${H - padB} Z`} />
                    </clipPath>
                </defs>
                <g clipPath={`url(#${clipId})`}>
                    {slices.map((s) => (
                        <rect
                            key={s.fromMeters}
                            x={x(s.fromMeters)}
                            width={Math.max(x(s.toMeters) - x(s.fromMeters) - 1.5, 1)}
                            y={0}
                            height={H - padB}
                            className={s.locked ? 'fill-amber-500' : 'fill-brand-500'}
                            opacity={selected === s.fromMeters ? 1 : shade(s.paceSecondsPerKm)}
                        />
                    ))}
                </g>
                <path d={line} className="fill-none stroke-neutral-800" strokeWidth={1.5} vectorEffect="non-scaling-stroke" />
                {slices.map((s) => (
                    <rect
                        key={`hit-${s.fromMeters}`}
                        x={x(s.fromMeters)}
                        width={x(s.toMeters) - x(s.fromMeters)}
                        y={0}
                        height={H}
                        fill="transparent"
                        className="cursor-pointer"
                        onClick={() => onSelect?.(s.fromMeters)}
                    >
                        <title>{`km ${Math.ceil(s.toMeters / 1000)} · ${clock(s.paceSecondsPerKm)}/km`}</title>
                    </rect>
                ))}
            </svg>
            {markers.map((m) => {
                const Icon = MARKER_ICON[m.kind];
                return (
                    <span
                        key={m.id}
                        className="pointer-events-none absolute top-0 flex h-5 w-5 -translate-x-1/2 items-center justify-center rounded-full bg-white text-neutral-700 shadow ring-1 ring-neutral-200"
                        style={{ left: `${(m.atMeters / maxD) * 100}%` }}
                        title={m.label}
                    >
                        <Icon size={11} />
                    </span>
                );
            })}
            <div className="pointer-events-none absolute inset-x-0 bottom-0 flex h-5 justify-between px-0.5 text-[11px] font-medium text-neutral-400">
                <span>0</span>
                <span>{Math.round(maxD / 2000)} km</span>
                <span>{(maxD / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} km</span>
            </div>
            {hasProfile && <span className="pointer-events-none absolute left-1 top-6 text-[11px] font-medium text-neutral-400">{Math.round(maxE)} m</span>}
        </div>
    );
}
