import { useMemo, useState } from 'react';
import { type Conditions, type Marker, type RacePlanData, rebalance } from './domain';
import { conditionsFactor, nutritionPlan } from './insights';

export type PlanSheet =
    | { kind: 'target' }
    | { kind: 'start' }
    | { kind: 'nutrition' }
    | { kind: 'slice'; fromMeters: number }
    | { kind: 'marker'; marker: Marker | null; atMeters: number }
    | null;

export type PlanView = 'km' | '5km' | 'sections';
export type PlanTab = 'pace' | 'form' | 'nutrition' | 'weather';

/**
 * Editing state of a race plan, shared by the page container and Storybook:
 * the draft (target, fixed paces, markers, start time, conditions, nutrition),
 * the open sheet and the view. The plan is paced for the target as adjusted
 * by the conditions; gels are placed on that plan. Saving is the container's
 * job (`draft` is what it sends).
 */
export function useRacePlanEditor(plan: RacePlanData, initial: { sheet?: PlanSheet; view?: PlanView; tab?: PlanTab } = {}) {
    const [targetSeconds, setTarget] = useState(plan.targetSeconds);
    const [locks, setLocks] = useState(plan.locks);
    const [markers, setMarkers] = useState(plan.markers);
    const [startTime, setStartTime] = useState(plan.startTime);
    const [conditions, setConditions] = useState<Conditions>(plan.conditions);
    const [gelEveryMinutes, setGelEvery] = useState(plan.gelEveryMinutes);
    const [sheet, setSheet] = useState<PlanSheet>(initial.sheet ?? null);
    const [view, setView] = useState<PlanView>(initial.view ?? 'km');
    const [tab, setTab] = useState<PlanTab>(initial.tab ?? 'pace');

    const factor = conditionsFactor(conditions);
    const expectedSeconds = Math.round(targetSeconds * factor);
    // The server's kilometres are paced for plan.targetSeconds without locks: rebalance from them.
    const result = useMemo(() => rebalance(plan.kilometres, expectedSeconds, locks), [plan.kilometres, expectedSeconds, locks]);
    const nutrition = useMemo(() => nutritionPlan(result.slices, gelEveryMinutes), [result.slices, gelEveryMinutes]);
    const allMarkers = useMemo(() => [...markers, ...nutrition.gels].sort((a, b) => a.atMeters - b.atMeters), [markers, nutrition.gels]);

    const draft = { targetSeconds, locks, markers, startTime, conditions, gelEveryMinutes };
    const saved = {
        targetSeconds: plan.targetSeconds,
        locks: plan.locks,
        markers: plan.markers,
        startTime: plan.startTime,
        conditions: plan.conditions,
        gelEveryMinutes: plan.gelEveryMinutes,
    };
    const dirty = JSON.stringify(draft) !== JSON.stringify(saved);

    return {
        targetSeconds,
        expectedSeconds,
        factor,
        locks,
        markers,
        allMarkers,
        nutrition,
        startTime,
        conditions,
        gelEveryMinutes,
        result,
        sheet,
        view,
        tab,
        dirty,
        draft,
        setView,
        setTab,
        setSheet,
        setTarget,
        setStartTime,
        setConditions,
        setGelEvery,
        lock: (fromMeters: number, pace: number | null) =>
            setLocks((l) => {
                const next = { ...l };
                if (pace === null) delete next[fromMeters];
                else next[fromMeters] = pace;
                return next;
            }),
        saveMarker: (m: Marker) => setMarkers((all) => [...all.filter((x) => x.id !== m.id), m].sort((a, b) => a.atMeters - b.atMeters)),
        removeMarker: (id: string) => setMarkers((all) => all.filter((x) => x.id !== id)),
        reset: () => {
            setTarget(saved.targetSeconds);
            setLocks(saved.locks);
            setMarkers(saved.markers);
            setStartTime(saved.startTime);
            setConditions(saved.conditions);
            setGelEvery(saved.gelEveryMinutes);
        },
    };
}

export type RacePlanEditor = ReturnType<typeof useRacePlanEditor>;
