import { CloudRain, Thermometer, Wind } from 'lucide-react';

export interface RaceWeatherInfo {
    kind: 'FORECAST' | 'NORMALS';
    tMax: number;
    tMin: number;
    rainChance: number;
    wind: number;
    years?: number;
    advice: string[];
}

const deg = (t: number) => `${Math.round(t)}°`;

/** Race-day weather: the forecast when close, else the normals at that date. Pure. */
export function RaceWeatherBlock({ weather }: { weather: RaceWeatherInfo | null | undefined }) {
    if (!weather) return null;
    return (
        <section className="space-y-2">
            <h2 className="text-sm font-bold text-neutral-800">{weather.kind === 'FORECAST' ? 'Météo prévue' : 'Météo habituelle à cette date'}</h2>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-neutral-700">
                <span className="inline-flex items-center gap-1">
                    <Thermometer size={15} className="text-amber-500" /> {deg(weather.tMin)} → {deg(weather.tMax)}
                </span>
                <span className="inline-flex items-center gap-1">
                    <CloudRain size={15} className="text-sky-500" /> {weather.kind === 'FORECAST' ? 'pluie' : 'jours de pluie'} {weather.rainChance} %
                </span>
                <span className="inline-flex items-center gap-1">
                    <Wind size={15} className="text-neutral-400" /> {Math.round(weather.wind)} km/h
                </span>
            </div>
            {weather.advice.length > 0 && (
                <ul className="list-disc space-y-0.5 pl-5 text-xs text-neutral-600">
                    {weather.advice.map((a) => (
                        <li key={a}>{a}</li>
                    ))}
                </ul>
            )}
            <p className="text-[11px] text-neutral-400">
                {weather.kind === 'NORMALS' && weather.years ? `Moyenne des ${weather.years} dernières années (± 3 jours) · ` : ''}
                Météo :{' '}
                <a href="https://open-meteo.com/" target="_blank" rel="noreferrer" className="underline">
                    Open-Meteo
                </a>
            </p>
        </section>
    );
}
