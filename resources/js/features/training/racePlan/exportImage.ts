/**
 * Race-day exports drawn on a canvas: a lock-screen wallpaper (iPhone 15
 * resolution) and a pace wristband, shared (phone) or downloaded (desktop).
 */
import { clock } from '../objectives';
import type { RaceDayData } from './RaceDayScreen';

const FONT = "'Plus Jakarta Sans', system-ui, sans-serif";

function canvas(width: number, height: number): [HTMLCanvasElement, CanvasRenderingContext2D] {
    const c = document.createElement('canvas');
    c.width = width;
    c.height = height;
    const ctx = c.getContext('2d');
    if (!ctx) throw new Error('Canvas unavailable');
    return [c, ctx];
}

function fit(ctx: CanvasRenderingContext2D, text: string, max: number): string {
    let t = text;
    while (t.length > 1 && ctx.measureText(t).width > max) t = t.slice(0, -2);
    return t === text ? t : `${t}…`;
}

/** 1179 × 2556: the target, every section's clock, the gels — below the lock screen's clock. */
export function drawWallpaper(data: RaceDayData): HTMLCanvasElement {
    const [c, ctx] = canvas(1179, 2556);
    const bg = ctx.createLinearGradient(0, 0, 0, 2556);
    bg.addColorStop(0, '#171717');
    bg.addColorStop(1, '#103829');
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, 1179, 2556);
    ctx.textAlign = 'center';
    ctx.fillStyle = 'rgba(255,255,255,.55)';
    ctx.font = `600 40px ${FONT}`;
    ctx.fillText(fit(ctx, data.label.toUpperCase(), 1000), 590, 900);
    ctx.fillStyle = '#fff';
    ctx.font = `800 190px ${FONT}`;
    ctx.fillText(clock(data.targetSeconds), 590, 1100);
    let y = 1260;
    const rowH = Math.min(96, 900 / Math.max(data.sections.length, 1));
    for (const s of data.sections) {
        ctx.textAlign = 'left';
        ctx.fillStyle = 'rgba(255,255,255,.75)';
        ctx.font = `500 ${Math.round(rowH * 0.42)}px ${FONT}`;
        ctx.fillText(fit(ctx, s.name ?? '', 680), 110, y);
        ctx.textAlign = 'right';
        ctx.fillStyle = '#fff';
        ctx.font = `800 ${Math.round(rowH * 0.48)}px ${FONT}`;
        ctx.fillText(clock(s.elapsedSeconds), 1069, y);
        y += rowH;
    }
    if (data.gels.length) {
        ctx.textAlign = 'center';
        ctx.fillStyle = '#fcd34d';
        ctx.font = `700 44px ${FONT}`;
        ctx.fillText(`⚡ ${data.gels.map((g) => `km ${Math.round(g.atMeters / 1000)}`).join(' · ')}`, 590, 2300);
    }
    return c;
}

/** A printable band: km and clock in two columns, gels marked. */
export function drawWristband(data: RaceDayData): HTMLCanvasElement {
    const half = Math.ceil(data.kilometres.length / 2);
    const rowH = 46;
    const [c, ctx] = canvas(700, 110 + half * rowH);
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, c.width, c.height);
    ctx.fillStyle = '#525252';
    ctx.font = `700 26px ${FONT}`;
    ctx.textAlign = 'center';
    ctx.fillText(fit(ctx, `${data.label} · ${clock(data.targetSeconds)}`, 660), 350, 50);
    [data.kilometres.slice(0, half), data.kilometres.slice(half)].forEach((col, ci) => {
        col.forEach((k, i) => {
            const x = 30 + ci * 340;
            const y = 100 + i * rowH;
            const gel = data.gels.some((g) => g.atMeters > k.fromMeters && g.atMeters <= k.toMeters);
            ctx.textAlign = 'left';
            ctx.fillStyle = '#737373';
            ctx.font = `700 26px ${FONT}`;
            ctx.fillText(`${Math.ceil(k.toMeters / 1000)}${gel ? ' ⚡' : ''}`, x, y);
            ctx.textAlign = 'right';
            ctx.fillStyle = '#111';
            ctx.font = `800 28px ${FONT}`;
            ctx.fillText(clock(k.elapsedSeconds), x + 300, y);
            ctx.fillStyle = '#e5e5e5';
            ctx.fillRect(x, y + 14, 300, 1);
        });
    });
    return c;
}

/** Shares the image on a phone (save to Photos), downloads it elsewhere. */
export async function shareOrDownload(c: HTMLCanvasElement, filename: string): Promise<void> {
    const blob = await new Promise<Blob | null>((resolve) => c.toBlob(resolve, 'image/png'));
    if (!blob) return;
    const file = new File([blob], filename, { type: 'image/png' });
    if (navigator.canShare?.({ files: [file] })) {
        try {
            await navigator.share({ files: [file] });
            return;
        } catch {
            // Cancelled or refused: fall back to a download.
        }
    }
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** Prints the wristband alone. */
export function printWristband(data: RaceDayData): void {
    const img = document.createElement('img');
    img.src = drawWristband(data).toDataURL('image/png');
    img.id = 'print-only';
    img.style.width = '6.5cm';
    document.body.appendChild(img);
    const done = () => {
        img.remove();
        window.removeEventListener('afterprint', done);
    };
    window.addEventListener('afterprint', done);
    img.onload = () => window.print();
}
