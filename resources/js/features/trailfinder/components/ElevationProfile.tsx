import { useRef, useState } from 'react';
import type { PointerEvent as ReactPointerEvent } from 'react';
import type { TrackPoint } from '../domain/types';

/**
 * Elevation profile of a race track (no pace: the race has not been run yet).
 * Grey area + brand outline, km ticks, hover crosshair with km / altitude.
 */
export function ElevationProfile({ track, height = 160 }: { track: TrackPoint[]; height?: number }) {
    const ref = useRef<HTMLDivElement>(null);
    const [hover, setHover] = useState<number | null>(null);
    if (track.length < 2) return null;

    const W = 800;
    const H = height;
    const padT = 10;
    const padB = 22;
    const maxD = track[track.length - 1].d || 1;
    const elevs = track.map((p) => p.e);
    const minE = Math.min(...elevs);
    const maxE = Math.max(...elevs);
    const x = (d: number) => (d / maxD) * W;
    const y = (e: number) => H - padB - ((e - minE) / (maxE - minE || 1)) * (H - padT - padB);

    const line = track.map((p, i) => `${i ? 'L' : 'M'} ${x(p.d).toFixed(1)} ${y(p.e).toFixed(1)}`).join(' ');
    const area = `${line} L ${W} ${H - padB} L 0 ${H - padB} Z`;
    const step = Math.max(1, Math.round(maxD / 1000 / 5));
    const ticks: number[] = [];
    for (let km = 0; km * 1000 <= maxD - step * 600; km += step) ticks.push(km);
    ticks.push(Math.round(maxD / 1000));

    function onMove(e: ReactPointerEvent<HTMLDivElement>) {
        if (!ref.current) return;
        const rect = ref.current.getBoundingClientRect();
        const target = Math.min(1, Math.max(0, (e.clientX - rect.left) / rect.width)) * maxD;
        let best = 0;
        for (let i = 1; i < track.length; i++) if (Math.abs(track[i].d - target) < Math.abs(track[best].d - target)) best = i;
        setHover(best);
    }

    const h = hover !== null ? track[hover] : null;

    return (
        <div ref={ref} className="relative select-none" onPointerMove={onMove} onPointerLeave={() => setHover(null)}>
            <svg viewBox={`0 0 ${W} ${H}`} preserveAspectRatio="none" className="block w-full" style={{ height }}>
                <path d={area} className="fill-neutral-200/70" />
                <path d={line} className="fill-none stroke-brand-500" strokeWidth={2} vectorEffect="non-scaling-stroke" />
                {h && (
                    <line
                        x1={x(h.d)}
                        x2={x(h.d)}
                        y1={padT}
                        y2={H - padB}
                        className="stroke-neutral-400"
                        strokeDasharray="3 3"
                        vectorEffect="non-scaling-stroke"
                    />
                )}
            </svg>
            <div className="pointer-events-none absolute inset-x-0 bottom-0 h-5">
                {ticks.map((km) => (
                    <span
                        key={km}
                        className="absolute top-1 whitespace-nowrap text-[11px] font-medium text-neutral-400"
                        style={{
                            left: `${((km * 1000) / maxD) * 100}%`,
                            transform: km === 0 ? 'none' : (km * 1000) / maxD > 0.9 ? 'translateX(-100%)' : 'translateX(-50%)',
                        }}
                    >
                        {km} km
                    </span>
                ))}
            </div>
            <div className="pointer-events-none absolute left-2 top-1 text-[11px] font-medium text-neutral-400">{Math.round(maxE)} m</div>
            <div className="pointer-events-none absolute bottom-6 left-2 text-[11px] font-medium text-neutral-400">{Math.round(minE)} m</div>
            {h && (
                <div
                    className="pointer-events-none absolute top-1 -translate-x-1/2 rounded-md bg-neutral-900 px-2 py-1 text-[11px] font-semibold text-white tabular-nums"
                    style={{ left: `${(h.d / maxD) * 100}%` }}
                >
                    {(h.d / 1000).toLocaleString('fr-FR', {
                        maximumFractionDigits: 1,
                    })}{' '}
                    km · {Math.round(h.e)} m
                </div>
            )}
        </div>
    );
}
