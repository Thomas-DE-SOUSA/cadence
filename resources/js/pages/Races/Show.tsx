import { Head, router } from '@inertiajs/react';
import { useRef, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { AppLayout } from '@/layouts/AppLayout';
import type { RaceDetail } from '@/features/trailfinder/domain/types';
import { MakeObjectiveDialog } from '@/features/trailfinder/views/MakeObjectiveDialog';
import { ParticipationDialog } from '@/features/trailfinder/views/ParticipationDialog';
import { RaceDetailView } from '@/features/trailfinder/views/RaceDetailView';

interface Props {
    race: RaceDetail;
    today: string;
}

const DAY = 86_400_000;

/** "h:mm:ss" or "mm:ss" → seconds; null when empty or not a time. */
function seconds(time: string): number | null {
    const parts = time.trim().split(':').map(Number);
    if (parts.length < 2 || parts.length > 3 || parts.some((n) => !Number.isInteger(n) || n < 0)) return null;
    return parts.reduce((total, n) => total * 60 + n, 0) || null;
}

/** Container of a race page: the edition, "Mon objectif" → a Cadence program. */
export default function RaceShow({ race, today }: Props) {
    const longest = race.events[race.events.length - 1]?.id ?? '';
    const [eventId, setEventId] = useState(longest);
    const [objectiveOpen, setObjectiveOpen] = useState(false);
    const [priority, setPriority] = useState<'A' | 'B' | 'C'>('A');
    const [goalTime, setGoalTime] = useState('');
    const [startDate, setStartDate] = useState(() => new Date(new Date(today).getTime() + DAY).toISOString().slice(0, 10));
    const [saving, setSaving] = useState(false);
    const [uploading, setUploading] = useState(false);
    const gpxInput = useRef<HTMLInputElement>(null);
    const runInput = useRef<HTMLInputElement>(null);
    const [participationOpen, setParticipationOpen] = useState(false);
    const [runId, setRunId] = useState<string | null>(null);
    const [sendingRun, setSendingRun] = useState(false);

    const participate = (data: { activity_id?: string; gpx?: File }) => {
        setSendingRun(true);
        router.post(
            `/races/${race.raceId}/${race.date}/participation`,
            { event: race.events.length ? eventId : null, ...data },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => setParticipationOpen(false),
                onError: (errors) => toast.error(errors.participation ?? errors.gpx ?? errors.activity_id ?? "La course n'a pas pu être ajoutée."),
                onFinish: () => setSendingRun(false),
            },
        );
    };

    const sendTrack = (file: File) => {
        setUploading(true);
        router.post(
            `/races/${race.raceId}/${race.date}/tracks`,
            { event: eventId, gpx: file },
            {
                forceFormData: true,
                preserveScroll: true,
                onError: (errors) => toast.error(errors.gpx ?? errors.event ?? "Le tracé n'a pas pu être ajouté."),
                onFinish: () => setUploading(false),
            },
        );
    };

    const event = race.events.find((e) => e.id === eventId) ?? null;
    const weeks = Math.max(1, Math.round((new Date(race.date).getTime() - new Date(startDate).getTime()) / (7 * DAY)));

    const createProgram = () => {
        const target = seconds(goalTime);
        setSaving(true);
        router.post(
            '/program',
            {
                name: race.name,
                goal: event ? `${race.name} — ${event.name}` : race.name,
                target_race_name: race.name,
                target_race_date: race.date,
                start_date: startDate,
                end_date: race.date,
                priority,
                objectives:
                    target && event
                        ? [{ type: 'RACE_TIME', label: `${event.name} en ${goalTime}`, target_distance_meters: event.distanceMeters, target_seconds: target }]
                        : [],
            },
            { onFinish: () => setSaving(false) },
        );
    };

    return (
        <>
            <Head title={race.name} />
            <RaceDetailView
                race={race}
                today={today}
                selectedEventId={eventId}
                onBack={() => (window.history.length > 1 ? window.history.back() : router.visit('/races'))}
                onSelectEvent={setEventId}
                onTarget={() => setObjectiveOpen(true)}
                onOpenProgram={() => race.programId && router.visit(`/program/${race.programId}`)}
                onOpenEdition={(editionId) => router.visit(`/races/${editionId}`)}
                onAddTrack={
                    race.canEdit
                        ? (id) => {
                              setEventId(id);
                              gpxInput.current?.click();
                          }
                        : undefined
                }
                addingTrack={uploading}
                onParticipate={() => {
                    setRunId(race.candidates?.[0]?.activityId ?? null);
                    setParticipationOpen(true);
                }}
                onRemoveParticipation={() => router.delete(`/races/${race.raceId}/${race.date}/participation`, { preserveScroll: true })}
            />
            <ParticipationDialog
                open={participationOpen}
                raceName={race.name}
                year={new Date(race.date).getFullYear()}
                events={race.events}
                eventId={eventId}
                candidates={race.candidates ?? []}
                selectedActivityId={runId}
                preview={null}
                onChange={(p) => {
                    if (p.eventId) setEventId(p.eventId);
                    if (p.selectedActivityId !== undefined) setRunId(p.selectedActivityId);
                }}
                onUpload={() => runInput.current?.click()}
                onClose={() => setParticipationOpen(false)}
                onSubmit={runId && !sendingRun ? () => participate({ activity_id: runId }) : undefined}
            />
            <input
                ref={runInput}
                type="file"
                accept=".gpx,application/gpx+xml,application/xml,text/xml"
                className="hidden"
                onChange={(e) => {
                    const file = e.target.files?.[0];
                    e.target.value = '';
                    if (file) participate({ gpx: file });
                }}
            />
            <input
                ref={gpxInput}
                type="file"
                accept=".gpx,application/gpx+xml,application/xml,text/xml"
                className="hidden"
                onChange={(e) => {
                    const file = e.target.files?.[0];
                    e.target.value = '';
                    if (file) sendTrack(file);
                }}
            />
            <MakeObjectiveDialog
                open={objectiveOpen}
                raceName={race.name}
                raceDate={race.date}
                events={race.events}
                eventId={eventId}
                priority={priority}
                goalTime={goalTime}
                startDate={startDate}
                weeks={weeks}
                onChange={(p) => {
                    if (p.eventId) setEventId(p.eventId);
                    if (p.priority) setPriority(p.priority);
                    if (p.goalTime !== undefined) setGoalTime(p.goalTime);
                    if (p.startDate) setStartDate(p.startDate);
                }}
                onClose={() => setObjectiveOpen(false)}
                onSubmit={saving ? undefined : createProgram}
            />
        </>
    );
}

RaceShow.layout = (page: ReactNode) => <AppLayout fullBleed>{page}</AppLayout>;
