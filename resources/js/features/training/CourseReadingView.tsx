import { Mountain } from 'lucide-react';
import { Section } from '@/components/ui/Section';
import { Stat, StatRow } from '@/components/ui/Stat';
import { ElevationProfile } from '@/features/trailfinder/components/ElevationProfile';

export interface CourseReading {
    raceName: string;
    eventName: string;
    distanceMeters: number;
    elevationGainMeters: number | null;
    trail: boolean;
    profile: { d: number; e: number }[];
    terrain: 'FLAT' | 'ROLLING' | 'HILLY' | 'MOUNTAIN' | 'UNKNOWN';
    gainPerKm: number | null;
    longestClimb: { gainMeters: number; lengthMeters: number; gradePercent: number; startMeters: number } | null;
    steepestKm: { gradePercent: number; atMeters: number } | null;
    descentMeters: number | null;
    lastThirdShare: number | null;
    peakWeekGainMeters: number | null;
    advice: string[];
}

const TERRAIN: Record<CourseReading['terrain'], string> = {
    FLAT: 'Roulant',
    ROLLING: 'Vallonné',
    HILLY: 'Exigeant',
    MOUNTAIN: 'Montagne',
    UNKNOWN: 'D+ inconnu',
};

const km = (m: number) => (m / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 1 });

/** "Le parcours": the target race's course and what it asks of training. */
export function CourseReadingView({ course, onChange }: { course: CourseReading; onChange?: () => void }) {
    const c = course.longestClimb;

    return (
        <Section title={`Le parcours — ${course.eventName}`} icon={Mountain}>
            <StatRow className="grid-cols-3">
                <Stat value={`${km(course.distanceMeters)} km`} label="distance" />
                <Stat value={course.elevationGainMeters !== null ? `${course.elevationGainMeters} m` : '—'} label="D+" />
                <Stat value={TERRAIN[course.terrain]} label={course.gainPerKm !== null ? `${course.gainPerKm} m/km` : 'terrain'} />
            </StatRow>
            {course.profile.length > 1 && (
                <div className="mt-3">
                    <ElevationProfile track={course.profile.map((p) => ({ ...p, lat: 0, lon: 0 }))} height={110} />
                </div>
            )}
            {(c || course.steepestKm || course.lastThirdShare !== null) && (
                <ul className="mt-3 space-y-1 text-sm text-neutral-600">
                    {c && (
                        <li>
                            Plus longue montée : <b>{c.gainMeters} m</b> sur {km(c.lengthMeters)} km ({c.gradePercent} %), au km {km(c.startMeters)}
                        </li>
                    )}
                    {course.steepestKm && (
                        <li>
                            Kilomètre le plus raide : <b>{course.steepestKm.gradePercent} %</b>, au km {km(course.steepestKm.atMeters)}
                        </li>
                    )}
                    {course.lastThirdShare !== null && <li>{course.lastThirdShare} % du D+ dans le dernier tiers</li>}
                </ul>
            )}
            <p className="mt-4 text-xs font-semibold uppercase tracking-wide text-neutral-500">Ce que ça change à l'entraînement</p>
            <ul className="mt-1.5 list-disc space-y-1 pl-5 text-sm">
                {course.advice.map((a) => (
                    <li key={a}>{a}</li>
                ))}
            </ul>
            {course.profile.length < 2 && (
                <p className="mt-3 text-xs text-neutral-500">Ajoute le tracé GPX sur la fiche de la course pour une lecture montée par montée.</p>
            )}
            {onChange && (
                <button onClick={onChange} className="mt-3 cursor-pointer text-xs font-medium text-neutral-500 underline hover:text-neutral-800">
                    Changer de course
                </button>
            )}
        </Section>
    );
}
