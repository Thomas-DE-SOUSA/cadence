import { Clock3, CloudSun, Droplets, Map as MapIcon, Settings2, Zap } from 'lucide-react';
import { RaceWeatherBlock } from '@/features/trailfinder/components/RaceWeatherBlock';
import { type MapPin, TrackMap } from '@/features/trailfinder/components/TrackMap';
import { clock } from '../objectives';
import type { Conditions, Marker, PaceSlice, Weather } from './domain';
import { clockOfDay, MUD_LABELS, type NutritionPlan, scenarios, WIND_LABELS } from './insights';

const card = 'rounded-2xl bg-white p-4 ring-1 ring-neutral-200';
const title = 'flex items-center gap-1.5 text-sm font-bold text-neutral-800';

/**
 * Three scenarios (good day / target / hard day) with their clock at a few
 * points of the course, and the time of day when the start time is known. Pure.
 */
export function ScenariosCard({
    target,
    points,
    startTime,
    onEditStart,
}: {
    target: number;
    /** Where to show passages: the ends of these slices (5 km). */
    points: PaceSlice[];
    startTime: string | null;
    onEditStart: () => void;
}) {
    const list = scenarios(target);
    const finish = points[points.length - 1]?.elapsedSeconds || 1;
    return (
        <section className={card}>
            <div className="flex items-center justify-between">
                <p className={title}>
                    <Clock3 size={16} className="text-brand-500" /> Scénarios
                </p>
                <button onClick={onEditStart} className="rounded-full bg-neutral-100 px-3 py-1 text-xs font-semibold text-neutral-600">
                    {startTime ? `Départ ${startTime.replace(':', 'h')}` : 'Heure de départ ?'}
                </button>
            </div>
            <div className="mt-3 overflow-x-auto">
                <table className="w-full text-sm tabular-nums">
                    <thead>
                        <tr className="text-[11px] text-neutral-400">
                            <th className="pb-1 text-left font-medium" />
                            {list.map((s) => (
                                <th key={s.key} className={`pb-1 text-right font-semibold ${s.key === 'TARGET' ? 'text-brand-600' : ''}`}>
                                    {s.label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-neutral-100">
                        {points.map((p) => (
                            <tr key={p.toMeters}>
                                <td className="py-1.5 text-xs font-semibold text-neutral-500">
                                    {p === points[points.length - 1] ? 'Arrivée' : `km ${Math.round(p.toMeters / 1000)}`}
                                </td>
                                {list.map((s) => {
                                    const at = (p.elapsedSeconds / finish) * s.seconds;
                                    return (
                                        <td
                                            key={s.key}
                                            className={`py-1.5 text-right ${s.key === 'TARGET' ? 'font-bold text-neutral-900' : 'text-neutral-600'}`}
                                        >
                                            {clock(at)}
                                            {startTime && <span className="block text-[10px] font-normal text-neutral-400">{clockOfDay(startTime, at)}</span>}
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <p className="mt-2 text-xs text-neutral-500">Les supporters savent où et quand t'attendre ; toi, tu sais si tu es dans ta journée.</p>
        </section>
    );
}

/** Race-day weather and the expected ground: mud and wind slow the same effort. Pure. */
export function ConditionsCard({
    weather,
    conditions,
    target,
    expected,
    onChange,
}: {
    weather: Weather | null;
    conditions: Conditions;
    target: number;
    expected: number;
    onChange: (c: Conditions) => void;
}) {
    const chip = (on: boolean) => `rounded-full px-3 py-1.5 text-xs font-semibold ${on ? 'bg-neutral-900 text-white' : 'bg-neutral-100 text-neutral-600'}`;
    return (
        <section className={card}>
            <p className={title}>
                <CloudSun size={16} className="text-sky-500" /> Conditions du jour
            </p>
            <div className="mt-3">
                {weather ? <RaceWeatherBlock weather={weather} /> : <p className="text-sm text-neutral-500">Météo disponible 15 jours avant la course.</p>}
            </div>
            <p className="mt-4 text-xs font-bold uppercase tracking-wide text-neutral-400">Terrain</p>
            <div className="mt-1.5 flex flex-wrap gap-1.5">
                {MUD_LABELS.map((l, i) => (
                    <button key={l} onClick={() => onChange({ ...conditions, mud: i as Conditions['mud'] })} className={chip(conditions.mud === i)}>
                        {l}
                    </button>
                ))}
            </div>
            <p className="mt-3 text-xs font-bold uppercase tracking-wide text-neutral-400">Vent</p>
            <div className="mt-1.5 flex flex-wrap gap-1.5">
                {WIND_LABELS.map((l, i) => (
                    <button key={l} onClick={() => onChange({ ...conditions, wind: i as Conditions['wind'] })} className={chip(conditions.wind === i)}>
                        {l}
                    </button>
                ))}
            </div>
            <p className={`mt-3 rounded-lg px-3 py-2 text-sm ${expected > target ? 'bg-amber-50 text-amber-800' : 'bg-neutral-50 text-neutral-600'}`}>
                {expected > target ? (
                    <>
                        Même effort que pour {clock(target)} sur sec : compte <b className="tabular-nums">≈ {clock(expected)}</b>. Le plan est recalculé sur ce
                        temps.
                    </>
                ) : (
                    'Conditions neutres : le plan vise ton chrono.'
                )}
            </p>
        </section>
    );
}

/** Gels placed on the course from the plan's clock, carbs per hour, water. Pure. */
export function NutritionCard({
    nutrition,
    everyMinutes,
    startTime,
    slices,
    onSettings,
}: {
    nutrition: NutritionPlan;
    everyMinutes: number;
    startTime: string | null;
    slices: PaceSlice[];
    onSettings: () => void;
}) {
    const timeAt = (meters: number) => {
        const s = slices.find((x) => meters <= x.toMeters) ?? slices[slices.length - 1];
        const before = slices[slices.indexOf(s) - 1]?.elapsedSeconds ?? 0;
        return before + ((meters - s.fromMeters) / (s.toMeters - s.fromMeters)) * (s.elapsedSeconds - before);
    };
    return (
        <section className={card}>
            <div className="flex items-center justify-between">
                <p className={title}>
                    <Zap size={16} className="text-amber-500" /> Nutrition
                </p>
                <button onClick={onSettings} className="flex items-center gap-1 rounded-full bg-neutral-100 px-3 py-1 text-xs font-semibold text-neutral-600">
                    <Settings2 size={13} /> {everyMinutes ? `1 gel / ${everyMinutes} min` : 'Désactivée'}
                </button>
            </div>
            {nutrition.gels.length === 0 ? (
                <p className="mt-2 text-sm text-neutral-500">Pas de plan de gels. Sous 1h15 d'effort, l'eau suffit souvent.</p>
            ) : (
                <>
                    <div className="mt-3 grid grid-cols-3 gap-2 text-center">
                        <div className="rounded-xl bg-amber-50 py-2">
                            <p className="text-lg font-bold text-amber-700">{nutrition.gels.length}</p>
                            <p className="text-[11px] text-amber-700/80">gels</p>
                        </div>
                        <div className="rounded-xl bg-amber-50 py-2">
                            <p className="text-lg font-bold text-amber-700">{nutrition.carbsPerHour} g</p>
                            <p className="text-[11px] text-amber-700/80">glucides / h</p>
                        </div>
                        <div className="rounded-xl bg-sky-50 py-2">
                            <p className="text-lg font-bold text-sky-700">15–20′</p>
                            <p className="text-[11px] text-sky-700/80">quelques gorgées</p>
                        </div>
                    </div>
                    <ul className="mt-3 divide-y divide-neutral-100">
                        {nutrition.gels.map((g) => {
                            const t = timeAt(g.atMeters);
                            return (
                                <li key={g.id} className="flex items-center gap-2 py-1.5 text-sm">
                                    <Zap size={14} className="text-amber-500" />
                                    <span className="font-semibold text-neutral-800">{g.label.split(' (')[0]}</span>
                                    <span className="ml-auto tabular-nums text-neutral-500">
                                        km {(g.atMeters / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} · {clock(t)}
                                        {startTime && ` · ${clockOfDay(startTime, t)}`}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                    <p className="mt-2 flex items-start gap-1.5 text-xs text-neutral-500">
                        <Droplets size={13} className="mt-0.5 shrink-0 text-sky-500" /> Teste ces gels à l'entraînement, sur la sortie longue, jamais pour la
                        première fois le jour J.
                    </p>
                </>
            )}
        </section>
    );
}

/** The course on a map with kilometre posts every 5 km and the markers. */
export function CourseMapCard({ profile, markers }: { profile: { d: number; e: number; lat?: number; lon?: number }[]; markers: Marker[] }) {
    const points = profile
        .filter((p) => p.lat !== undefined && p.lon !== undefined)
        .map((p) => ({ d: p.d, e: p.e, lat: p.lat as number, lon: p.lon as number }));
    if (points.length < 2) return null;
    const at = (m: number) => points.reduce((best, p) => (Math.abs(p.d - m) < Math.abs(best.d - m) ? p : best), points[0]);
    const end = points[points.length - 1].d;
    const pins: MapPin[] = [];
    for (let m = 5000; m < end - 1000; m += 5000) pins.push({ ...at(m), text: String(m / 1000), title: `km ${m / 1000}`, tone: 'km' });
    for (const mk of markers) pins.push({ ...at(mk.atMeters), text: MARKER_TEXT[mk.kind], title: mk.label, tone: 'marker' });
    return (
        <section className="overflow-hidden rounded-2xl bg-white ring-1 ring-neutral-200">
            <p className={`${title} px-4 pt-4`}>
                <MapIcon size={16} className="text-brand-500" /> Parcours
            </p>
            <TrackMap lines={[{ points, color: '#1c855a' }]} pins={pins} zoomControl={false} className="mt-3 h-56 w-full" />
        </section>
    );
}

const MARKER_TEXT = { AID: '💧', GEL: '⚡', WATCH: '!' } as const;
