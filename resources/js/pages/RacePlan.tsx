import { Head, Link, router } from '@inertiajs/react';
import { Flag } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { AppLayout } from '@/layouts/AppLayout';
import type { RacePlanData, Weather } from '@/features/training/racePlan/domain';
import { review } from '@/features/training/racePlan/insights';
import { RaceDayScreen } from '@/features/training/racePlan/RaceDayScreen';
import { raceDayOf } from '@/features/training/racePlan/raceDay';
import { RacePlanScreen } from '@/features/training/racePlan/RacePlanScreen';
import { RaceReviewScreen } from '@/features/training/racePlan/RaceReviewScreen';
import { useRacePlanEditor } from '@/features/training/racePlan/useRacePlanEditor';

interface Props {
    programId: string;
    programName: string;
    plan: (RacePlanData & { weatherUrl: string | null }) | null;
}

type Mode = 'plan' | 'day' | 'review';

/** Container of "Plan de course": the plan, its race-day screen, and the review once the race is run. */
export default function RacePlan({ programId, programName, plan }: Props) {
    if (!plan) {
        return (
            <div className="flex h-full flex-col items-center justify-center gap-3 bg-neutral-100 px-6 dark:bg-neutral-50 text-center">
                <Head title="Plan de course" />
                <span className="flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-600">
                    <Flag size={22} />
                </span>
                <p className="text-lg font-bold text-neutral-900">Pas encore de plan de course</p>
                <p className="max-w-xs text-sm text-neutral-500">
                    Ajoute à « {programName} » un objectif chrono, avec une distance et un temps : le plan se construit tout seul.
                </p>
                <Link href={`/program/${programId}`} className="mt-2 rounded-xl bg-brand-500 px-5 py-3 text-[15px] font-bold text-white">
                    Ajouter un objectif
                </Link>
            </div>
        );
    }
    return <Plan plan={plan} />;
}

function Plan({ plan }: { plan: RacePlanData & { weatherUrl: string | null } }) {
    const [weather, setWeather] = useState<Weather | null>(null);
    useEffect(() => {
        if (!plan.weatherUrl) return;
        let live = true;
        fetch(plan.weatherUrl, { headers: { Accept: 'application/json' } })
            .then((r) => (r.ok ? r.json() : { weather: null }))
            .then((d: { weather: Weather | null }) => live && setWeather(d.weather))
            .catch(() => undefined);
        return () => {
            live = false;
        };
    }, [plan.weatherUrl]);
    const data = { ...plan, weather };

    const editor = useRacePlanEditor(data);
    const [mode, setMode] = useState<Mode>(() => (plan.actual ? 'review' : new URLSearchParams(window.location.search).has('jour-j') ? 'day' : 'plan'));
    const [saving, setSaving] = useState(false);
    const back = () => router.visit(`/program/${plan.programId}`);

    const save = () => {
        const d = editor.draft;
        setSaving(true);
        router.put(
            `/program/${plan.programId}/race-plan`,
            {
                target_seconds: d.targetSeconds,
                locks: Object.fromEntries(Object.entries(d.locks).map(([k, v]) => [k, Math.round(v)])),
                markers: d.markers.map((m) => ({ id: m.id, at_meters: m.atMeters, kind: m.kind, label: m.label })),
                start_time: d.startTime,
                mud: d.conditions.mud,
                wind: d.conditions.wind,
                gel_every_minutes: d.gelEveryMinutes,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (errors) => toast.error(Object.values(errors)[0] ?? "Le plan n'a pas pu être enregistré."),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <>
            <Head title={`Plan de course · ${plan.label}`} />
            {mode === 'review' && plan.actual ? (
                <div className="relative h-full">
                    <RaceReviewScreen label={plan.label} review={review(editor.result.slices, plan.actual)} onBack={back} />
                    <button
                        onClick={() => setMode('plan')}
                        className="absolute right-4 top-3 rounded-full bg-neutral-900 px-3 py-1.5 text-xs font-bold text-white"
                    >
                        Voir le plan
                    </button>
                </div>
            ) : mode === 'day' ? (
                <RaceDayScreen data={raceDayOf(data, editor)} onBack={() => setMode('plan')} />
            ) : (
                <RacePlanScreen plan={data} editor={editor} saving={saving} onSave={save} onBack={back} onRaceDay={() => setMode('day')} />
            )}
        </>
    );
}

RacePlan.layout = (page: ReactNode) => <AppLayout fullBleed>{page}</AppLayout>;
