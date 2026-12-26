import { Flag } from 'lucide-react';
import { Section } from '@/components/ui/Section';
import { Stat, StatRow } from '@/components/ui/Stat';
import { formatDuration, formatPace, paceSecondsPerKm } from '@/features/activity/domain/format';
import { formatKm, trackGain } from '../domain/format';
import type { Participation, TrackPoint } from '../domain/types';

/** "Ma course" — the athlete's own run on this edition (their GPX, imported as an Activity). */
export function MyRunPanel({ run, officialTrack, onRemove }: { run: Participation; officialTrack: TrackPoint[]; onRemove?: () => void }) {
    const officialKm = officialTrack.length ? officialTrack[officialTrack.length - 1].d : null;
    const gap = officialKm ? run.distanceMeters - officialKm : null;
    return (
        <Section title={`Ma course · ${run.eventName}`} icon={Flag}>
            <StatRow className="grid-cols-3">
                <Stat value={formatDuration(run.movingSeconds)} label="Temps" />
                <Stat value={formatPace(paceSecondsPerKm(run.distanceMeters, run.movingSeconds)).replace('/km', '')} label="Allure /km" />
                <Stat value={`${run.elevationGainMeters ?? trackGain(run.track)} m`} label="D+ mesuré" />
            </StatRow>
            <p className="mt-2 text-xs text-neutral-500">
                {formatKm(run.distanceMeters)} enregistrés
                {gap !== null && ` (${gap >= 0 ? '+' : '−'}${Math.abs(Math.round(gap))} m vs tracé officiel)`} ·{' '}
                <a href={`/activities/${run.activityId}`} className="font-medium text-brand-600 hover:underline">
                    voir la sortie
                </a>
                {onRemove && (
                    <>
                        {' · '}
                        <button onClick={onRemove} className="font-medium text-neutral-500 hover:text-rose-600">
                            retirer
                        </button>
                    </>
                )}
            </p>
        </Section>
    );
}
