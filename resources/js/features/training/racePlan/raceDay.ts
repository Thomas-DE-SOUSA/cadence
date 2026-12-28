import { clock } from '../objectives';
import type { RacePlanData } from './domain';
import { gradeOf, sections } from './insights';
import type { RaceDayData } from './RaceDayScreen';
import type { RacePlanEditor } from './useRacePlanEditor';

/** What the "Jour J" screen shows, from the plan as currently edited. */
export function raceDayOf(plan: RacePlanData, ed: RacePlanEditor): RaceDayData {
    const slices = ed.result.slices;
    const cues: string[] = [];
    const heldKm = Math.max(1, Math.ceil((plan.distanceMeters * 0.12) / 1000));
    if (slices[0]) cues.push(`Départ retenu : ${clock(slices[0].paceSecondsPerKm)}/km jusqu'au km ${heldKm}`);
    const climb = slices.filter((s) => gradeOf(s) >= 2).sort((a, b) => b.gainMeters - a.gainMeters)[0];
    if (climb) cues.push(`Côte du km ${Math.ceil(climb.toMeters / 1000)} : l'effort, pas l'allure`);
    const gel = ed.nutrition.gels[0];
    cues.push(gel ? `Premier gel au km ${Math.round(gel.atMeters / 1000)}, puis toutes les ${ed.gelEveryMinutes} min` : 'Finir plus vite si tout va bien');
    return {
        label: plan.label,
        targetSeconds: ed.expectedSeconds,
        startTime: ed.startTime,
        sections: sections(slices, ed.allMarkers),
        kilometres: slices,
        gels: ed.nutrition.gels,
        cues,
    };
}
