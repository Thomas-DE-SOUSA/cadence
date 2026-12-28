import { ChevronLeft, CloudSun, Flag, Gauge, MapPin, Mountain, Pencil, Plus, Timer, Zap } from 'lucide-react';
import { useRef } from 'react';
import { clock } from '../objectives';
import { group, km, type PaceSlice, type RacePlanData } from './domain';
import { flatPace, heartRateFor, sections } from './insights';
import { PaceProfile } from './PaceProfile';
import { ConditionsCard, CourseMapCard, NutritionCard, ScenariosCard } from './PlanCards';
import { MarkerSheet, NutritionSheet, SliceSheet, StartSheet, TargetSheet } from './PlanSheets';
import { RealisticCard } from './RealisticCard';
import { SliceList } from './SliceList';
import type { PlanTab, PlanView, RacePlanEditor } from './useRacePlanEditor';

const TABS: { value: PlanTab; label: string; icon: typeof Gauge }[] = [
    { value: 'pace', label: 'Allures', icon: Timer },
    { value: 'form', label: 'Forme', icon: Gauge },
    { value: 'nutrition', label: 'Nutrition', icon: Zap },
    { value: 'weather', label: 'Météo', icon: CloudSun },
];

const VIEWS: { value: PlanView; label: string }[] = [
    { value: 'km', label: 'Par km' },
    { value: '5km', label: 'Par 5 km' },
    { value: 'sections', label: 'Sections' },
];

/**
 * "Plan de course" screen (phone first): target and average pace, the realistic
 * range and how it moved with the training, scenarios, race-day conditions,
 * nutrition, the pace laid over the course profile, the plan by km / 5 km /
 * sections, and the map. Everything is edited in bottom sheets; a sticky bar
 * appears once the draft differs from the saved plan.
 */
export function RacePlanScreen({
    plan,
    editor: ed,
    saving = false,
    onSave,
    onBack,
    onRaceDay,
}: {
    plan: RacePlanData;
    editor: RacePlanEditor;
    saving?: boolean;
    onSave: () => void;
    onBack: () => void;
    onRaceDay: () => void;
}) {
    const slices = ed.result.slices;
    const rows = ed.view === 'km' ? slices : ed.view === '5km' ? group(slices, 5000) : sections(slices, ed.allMarkers);
    const sheet = ed.sheet;
    const sliceOpen = sheet?.kind === 'slice' ? slices.find((s) => s.fromMeters === sheet.fromMeters) : undefined;
    const close = () => ed.setSheet(null);
    const scroller = useRef<HTMLDivElement>(null);
    const tabBar = useRef<HTMLDivElement>(null);
    // A new tab starts at its top: if the page was scrolled past the tab bar, bring the bar back to the top.
    const openTab = (tab: PlanTab) => {
        ed.setTab(tab);
        const [box, mark] = [scroller.current, tabBar.current];
        if (!box || !mark) return;
        // The mark sits just above the sticky bar, where the bar would be if it did not stick.
        const barTop = box.scrollTop + mark.getBoundingClientRect().top - box.getBoundingClientRect().top;
        if (box.scrollTop > barTop) box.scrollTop = barTop;
    };
    const effort = (s: PaceSlice) => {
        const flat = Math.abs(flatPace(s) - s.paceSecondsPerKm) >= 3 ? `≈ ${clock(flatPace(s))} à plat` : null;
        const hr = plan.heartRate ? heartRateFor(s, plan.heartRate, plan.distanceMeters) : null;
        return [flat, hr && `FC ${hr[0]}–${hr[1]}`].filter(Boolean).join(' · ') || null;
    };

    return (
        <div ref={scroller} className="h-full overflow-y-auto bg-neutral-100 dark:bg-neutral-50">
            <div className={`mx-auto max-w-lg space-y-3 px-4 pt-3 ${ed.dirty ? 'pb-28' : 'pb-8'}`}>
                <div className="flex items-center justify-between">
                    <button onClick={onBack} className="-ml-1 flex items-center gap-0.5 text-sm font-semibold text-neutral-500">
                        <ChevronLeft size={18} /> Programme
                    </button>
                    <button onClick={onRaceDay} className="flex items-center gap-1.5 rounded-full bg-neutral-900 px-3 py-1.5 text-xs font-bold text-white">
                        <Flag size={14} /> Mode Jour J
                    </button>
                </div>

                <section className="rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 p-4 text-white shadow-lg shadow-brand-500/20">
                    <p className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-white/80">
                        <Flag size={13} /> Plan de course
                    </p>
                    <h1 className="mt-1 text-lg font-bold leading-tight">{plan.label}</h1>
                    <button onClick={() => ed.setSheet({ kind: 'target' })} className="mt-3 flex w-full items-end justify-between gap-3 text-left">
                        <span>
                            <span className="flex items-center gap-2 text-4xl font-bold tabular-nums leading-none">
                                {clock(ed.targetSeconds)}
                                <span className="rounded-full bg-white/20 p-1.5">
                                    <Pencil size={14} />
                                </span>
                            </span>
                            <span className="mt-1.5 flex items-center gap-3 text-xs text-white/80">
                                <span className="inline-flex items-center gap-1">
                                    <MapPin size={12} /> {km(plan.distanceMeters)} km
                                </span>
                                {plan.gainMeters > 0 && (
                                    <span className="inline-flex items-center gap-1">
                                        <Mountain size={12} /> {plan.gainMeters} m D+
                                    </span>
                                )}
                            </span>
                        </span>
                        <span className="text-right">
                            <span className="block text-xl font-bold tabular-nums leading-none">
                                {clock(ed.expectedSeconds / (plan.distanceMeters / 1000))}
                            </span>
                            <span className="mt-1 block text-xs text-white/80">/km en moyenne</span>
                        </span>
                    </button>
                    {ed.expectedSeconds !== ed.targetSeconds && (
                        <p className="mt-3 rounded-lg bg-white/15 px-3 py-1.5 text-xs">
                            Avec les conditions prévues, même effort ≈ <b className="tabular-nums">{clock(ed.expectedSeconds)}</b>
                        </p>
                    )}
                </section>

                <div ref={tabBar} aria-hidden />
                <div className="sticky top-0 z-10 -mx-4 bg-neutral-100/95 px-4 dark:bg-neutral-50/95 py-2 backdrop-blur">
                    <div className="grid grid-cols-4 rounded-xl bg-neutral-200/70 p-1 text-[13px] font-semibold">
                        {TABS.map((t) => (
                            <button
                                key={t.value}
                                onClick={() => openTab(t.value)}
                                className={`flex flex-col items-center gap-0.5 rounded-lg py-1.5 ${ed.tab === t.value ? 'bg-white text-neutral-900 shadow-sm' : 'text-neutral-500'}`}
                            >
                                <t.icon size={16} />
                                {t.label}
                            </button>
                        ))}
                    </div>
                </div>

                {ed.tab === 'pace' && (
                    <>
                        <section className="overflow-hidden rounded-2xl bg-white ring-1 ring-neutral-200">
                            <div className="px-3 pt-3">
                                <PaceProfile
                                    profile={plan.profile}
                                    slices={slices}
                                    markers={ed.allMarkers}
                                    selected={sheet?.kind === 'slice' ? sheet.fromMeters : null}
                                    onSelect={(fromMeters) => ed.setSheet({ kind: 'slice', fromMeters })}
                                />
                                <p className="py-2 text-[11px] text-neutral-400">
                                    {plan.profiled
                                        ? 'Plus foncé = plus rapide · orange = allure fixée · touche un km pour le modifier'
                                        : 'Sans GPX : effort régulier sur tout le parcours'}
                                </p>
                            </div>

                            <div className="flex items-center justify-between gap-2 border-y border-neutral-100 px-4 py-2">
                                <div className="flex rounded-full bg-neutral-100 p-0.5 text-xs font-semibold">
                                    {VIEWS.map((v) => (
                                        <button
                                            key={v.value}
                                            onClick={() => ed.setView(v.value)}
                                            className={`rounded-full px-2.5 py-1.5 ${ed.view === v.value ? 'bg-white text-neutral-900 shadow-sm' : 'text-neutral-500'}`}
                                        >
                                            {v.label}
                                        </button>
                                    ))}
                                </div>
                                <button
                                    onClick={() => ed.setSheet({ kind: 'marker', marker: null, atMeters: Math.round(plan.distanceMeters / 2000) * 1000 })}
                                    className="flex shrink-0 items-center gap-1 rounded-full bg-brand-50 px-3 py-1.5 text-xs font-bold text-brand-700"
                                >
                                    <Plus size={14} /> Repère
                                </button>
                            </div>

                            <SliceList
                                slices={rows}
                                markers={ed.allMarkers}
                                editable={ed.view === 'km'}
                                effort={effort}
                                startTime={ed.startTime}
                                onSlice={(fromMeters) => ed.setSheet({ kind: 'slice', fromMeters })}
                                onMarker={(m) =>
                                    ed.setSheet(m.id.startsWith('auto-') ? { kind: 'nutrition' } : { kind: 'marker', marker: m, atMeters: m.atMeters })
                                }
                            />
                        </section>

                        <CourseMapCard profile={plan.profile} markers={ed.allMarkers} />
                    </>
                )}

                {ed.tab === 'form' && (
                    <>
                        <RealisticCard target={ed.targetSeconds} realistic={plan.realistic} onApply={ed.setTarget} />
                        <ScenariosCard
                            target={ed.expectedSeconds}
                            points={group(slices, 5000)}
                            startTime={ed.startTime}
                            onEditStart={() => ed.setSheet({ kind: 'start' })}
                        />
                    </>
                )}

                {ed.tab === 'nutrition' && (
                    <NutritionCard
                        nutrition={ed.nutrition}
                        everyMinutes={ed.gelEveryMinutes}
                        startTime={ed.startTime}
                        slices={slices}
                        onSettings={() => ed.setSheet({ kind: 'nutrition' })}
                    />
                )}

                {ed.tab === 'weather' && (
                    <ConditionsCard
                        weather={plan.weather}
                        conditions={ed.conditions}
                        target={ed.targetSeconds}
                        expected={ed.expectedSeconds}
                        onChange={ed.setConditions}
                    />
                )}
            </div>

            {ed.dirty && (
                <div className="fixed inset-x-0 bottom-[calc(4.25rem+env(safe-area-inset-bottom))] z-20 mx-auto flex max-w-lg gap-2 px-4">
                    <button
                        onClick={ed.reset}
                        className="rounded-xl bg-white px-4 py-3 text-[15px] font-semibold text-neutral-600 shadow-lg ring-1 ring-neutral-200"
                    >
                        Annuler
                    </button>
                    <button
                        onClick={onSave}
                        disabled={saving || !ed.result.feasible}
                        className="flex-1 rounded-xl bg-brand-500 px-4 py-3 text-[15px] font-bold text-white shadow-lg shadow-brand-500/30 disabled:opacity-50"
                    >
                        {saving ? 'Enregistrement…' : 'Enregistrer le plan'}
                    </button>
                </div>
            )}

            {sheet?.kind === 'target' && (
                <TargetSheet
                    open
                    seconds={ed.targetSeconds}
                    distanceMeters={plan.distanceMeters}
                    onClose={close}
                    onSave={(s) => {
                        ed.setTarget(s);
                        close();
                    }}
                />
            )}
            {sheet?.kind === 'start' && (
                <StartSheet
                    open
                    value={ed.startTime}
                    onClose={close}
                    onSave={(v) => {
                        ed.setStartTime(v);
                        close();
                    }}
                />
            )}
            {sheet?.kind === 'nutrition' && (
                <NutritionSheet
                    open
                    value={ed.gelEveryMinutes}
                    onClose={close}
                    onSave={(m) => {
                        ed.setGelEvery(m);
                        close();
                    }}
                />
            )}
            {sliceOpen && (
                <SliceSheet
                    key={sliceOpen.fromMeters}
                    open
                    slice={sliceOpen}
                    base={plan.kilometres}
                    target={ed.expectedSeconds}
                    locks={ed.locks}
                    onClose={close}
                    onSave={(pace) => {
                        ed.lock(sliceOpen.fromMeters, pace);
                        close();
                    }}
                />
            )}
            {sheet?.kind === 'marker' && (
                <MarkerSheet
                    open
                    marker={sheet.marker}
                    atMeters={sheet.atMeters}
                    distanceMeters={plan.distanceMeters}
                    onClose={close}
                    onSave={(m) => {
                        ed.saveMarker(m);
                        close();
                    }}
                    onRemove={(id) => {
                        ed.removeMarker(id);
                        close();
                    }}
                />
            )}
        </div>
    );
}
