import { Check, FileUp, Footprints } from 'lucide-react';
import { BottomSheet } from '@/components/ui/BottomSheet';
import { Stat, StatRow } from '@/components/ui/Stat';
import { formatDuration, formatPace, paceSecondsPerKm } from '@/features/activity/domain/format';
import { TrackMap } from '../components/TrackMap';
import { formatKm } from '../domain/format';
import type { RaceEventSummary, TrackPoint } from '../domain/types';

export interface CandidateActivity {
    activityId: string;
    date: string;
    distanceMeters: number;
    movingSeconds: number;
}

export interface ParticipationPreview {
    movingSeconds: number;
    distanceMeters: number;
    track: TrackPoint[];
    officialTrack: TrackPoint[];
    matchPercent: number;
}

export interface ParticipationDialogProps {
    open: boolean;
    raceName: string;
    year: number;
    events: RaceEventSummary[];
    eventId: string;
    /** Runs already in Cadence on that date — the GPX may already be there. */
    candidates: CandidateActivity[];
    selectedActivityId: string | null;
    preview: ParticipationPreview | null;
    onChange?: (patch: { eventId?: string; selectedActivityId?: string | null }) => void;
    onUpload?: () => void;
    onClose?: () => void;
    onSubmit?: () => void;
}

/** "J'y ai participé" — attach my GPX (new upload or an existing run) to a past edition. */
export function ParticipationDialog(p: ParticipationDialogProps) {
    return (
        <BottomSheet
            open={p.open}
            onClose={p.onClose}
            title="J'y ai participé"
            action={{ label: 'Ajouter', onClick: p.onSubmit, disabled: !p.preview && !p.selectedActivityId }}
        >
            <div className="space-y-4">
                <p className="text-sm text-neutral-500">
                    {p.raceName} · {p.year}
                </p>
                {p.events.length > 0 && (
                    <div>
                        <p className="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-neutral-500">Épreuve courue</p>
                        <div className="flex flex-wrap gap-1.5">
                            {p.events.map((e) => (
                                <button
                                    key={e.id}
                                    onClick={() => p.onChange?.({ eventId: e.id })}
                                    className={`rounded-full border px-3 py-1 text-xs font-medium ${e.id === p.eventId ? 'border-amber-500 bg-amber-500 text-white' : 'border-neutral-200 text-neutral-600 hover:bg-neutral-50'}`}
                                >
                                    {e.name}
                                </button>
                            ))}
                        </div>
                    </div>
                )}

                {p.preview ? (
                    <div className="space-y-3">
                        <div className="overflow-hidden rounded-xl border border-neutral-200">
                            <TrackMap
                                lines={[
                                    {
                                        points: p.preview.officialTrack,
                                        color: '#1c855a',
                                    },
                                    {
                                        points: p.preview.track,
                                        color: '#f97316',
                                        dashed: true,
                                    },
                                ]}
                                className="h-48"
                            />
                        </div>
                        <StatRow className="grid-cols-3">
                            <Stat value={formatDuration(p.preview.movingSeconds)} label="Temps" />
                            <Stat
                                value={formatPace(paceSecondsPerKm(p.preview.distanceMeters, p.preview.movingSeconds)).replace('/km', '')}
                                label="Allure /km"
                            />
                            <Stat value={`${p.preview.matchPercent} %`} label="Tracé reconnu" />
                        </StatRow>
                    </div>
                ) : (
                    <>
                        {p.candidates.length > 0 && (
                            <div>
                                <p className="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-neutral-500">Une sortie de ce jour-là ?</p>
                                <ul className="space-y-1.5">
                                    {p.candidates.map((c) => (
                                        <li key={c.activityId}>
                                            <button
                                                onClick={() =>
                                                    p.onChange?.({
                                                        selectedActivityId: c.activityId,
                                                    })
                                                }
                                                className={`flex w-full items-center gap-3 rounded-lg border px-3 py-2 text-left text-sm ${c.activityId === p.selectedActivityId ? 'border-amber-400 bg-amber-50 ring-1 ring-amber-200' : 'border-neutral-200 hover:bg-neutral-50'}`}
                                            >
                                                <Footprints size={16} className="text-neutral-400" />
                                                <span className="flex-1">
                                                    Sortie du{' '}
                                                    {new Date(c.date).toLocaleDateString('fr-FR', {
                                                        day: 'numeric',
                                                        month: 'long',
                                                    })}
                                                    <span className="block text-xs text-neutral-500">
                                                        {formatKm(c.distanceMeters)} · {formatDuration(c.movingSeconds)}
                                                    </span>
                                                </span>
                                                {c.activityId === p.selectedActivityId && <Check size={16} className="text-amber-600" />}
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        <button
                            onClick={p.onUpload}
                            className="flex w-full flex-col items-center gap-1.5 rounded-xl border-2 border-dashed border-neutral-200 px-4 py-6 text-sm text-neutral-500 transition-colors hover:border-amber-300 hover:bg-amber-50/40"
                        >
                            <FileUp size={22} className="text-neutral-400" />
                            <span className="font-medium text-neutral-700">Dépose ton GPX</span>
                            <span className="text-xs">ou clique pour le choisir · il sera enregistré comme une sortie</span>
                        </button>
                    </>
                )}
            </div>
        </BottomSheet>
    );
}
