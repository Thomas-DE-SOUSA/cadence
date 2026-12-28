import type { Meta, StoryObj } from '@storybook/react-vite';
import type { ReactNode } from 'react';
import { CadenceFrame } from '@/stories/CadenceFrame';
import { RacePlanEntry, type RacePlanSummary } from '../RacePlanEntry';
import { RaceReviewScreen } from '../RaceReviewScreen';
import { review } from '../insights';
import { actualRun, planStValentin } from './fixtures';

const summary: RacePlanSummary = {
    label: planStValentin.label,
    daysLeft: 47,
    targetSeconds: planStValentin.targetSeconds,
    realistic: planStValentin.realistic,
};

function Place({ where, children }: { where: string; children: ReactNode }) {
    return (
        <div>
            <p className="mb-1.5 text-xs font-bold uppercase tracking-wide text-neutral-400">{where}</p>
            {children}
        </div>
    );
}

/** The three ways into the plan, as they sit in their screens. */
function Entries() {
    return (
        <div className="h-full overflow-y-auto bg-neutral-100">
            <div className="mx-auto max-w-lg space-y-6 px-4 py-4">
                <Place where="Accueil · dès 8 semaines avant la course">
                    <RacePlanEntry plan={summary} variant="home" onOpen={() => undefined} />
                </Place>
                <Place where="Programme › Objectifs">
                    <RacePlanEntry plan={summary} variant="program" onOpen={() => undefined} />
                </Place>
                <Place where="Courses › fiche de la course (Trailfinder)">
                    <RacePlanEntry plan={summary} variant="race" onOpen={() => undefined} />
                </Place>
            </div>
        </div>
    );
}

const meta: Meta = { title: 'Entraînement/Plan de course/3. Accès et bilan' };
export default meta;

/** Où trouver le plan : Accueil (compte à rebours), Programme, fiche course. */
export const PointsDEntree: StoryObj = {
    render: () => (
        <CadenceFrame active="Accueil">
            <Entries />
        </CadenceFrame>
    ),
};

/** Après la course : prévu vs réel km par km, et ce que ça t'apprend. */
export const ApresLaCourse: StoryObj = {
    render: () => (
        <CadenceFrame active="Programme">
            <RaceReviewScreen label={planStValentin.label} review={review(planStValentin.kilometres, actualRun)} onBack={() => undefined} />
        </CadenceFrame>
    ),
};
