import type { Meta, StoryObj } from '@storybook/react-vite';
import type { ReactNode } from 'react';
import { CadenceFrame } from '@/stories/CadenceFrame';
import { AddByUrlDialog } from '../views/AddByUrlDialog';
import { ParticipationDialog } from '../views/ParticipationDialog';
import { extracted, extractedDuplicate, myRunTrack, racePastNotRan, racePastRan, raceUpcoming } from './fixtures';
import { DetailScreen, SearchScreen } from './screens';
import { AMBON, criteria, racesWithPast } from './fixtures';

const meta: Meta = { title: 'Trailfinder/3. Feuilles' };
export default meta;
type Story = StoryObj;

const r = raceUpcoming;
const v28 = r.events[1];
const behind = <SearchScreen initial={criteria} all={racesWithPast} origin={AMBON} />;

export const EnFaireMonObjectif: Story = {
    name: 'En faire mon objectif',
    render: () => (
        <CadenceFrame>
            <DetailScreen race={raceUpcoming} initialSheet="objective" />
        </CadenceFrame>
    ),
};

export const JyAiParticipe: Story = {
    name: "J'y ai participé — choisir",
    render: () => (
        <CadenceFrame>
            <DetailScreen race={racePastNotRan} initialSheet="participation" />
        </CadenceFrame>
    ),
};

export const JyAiParticipeApercu: Story = {
    name: "J'y ai participé — aperçu",
    render: () => (
        <CadenceFrame>
            <DetailScreen race={racePastNotRan} />
            <ParticipationDialog
                open
                raceName={r.name}
                year={2025}
                events={r.events}
                eventId="v28"
                candidates={[]}
                selectedActivityId={null}
                preview={{ movingSeconds: 9672, distanceMeters: 28336, track: myRunTrack(v28.track), officialTrack: v28.track, matchPercent: 97 }}
            />
        </CadenceFrame>
    ),
};

export const Corriger: Story = {
    render: () => (
        <CadenceFrame>
            <DetailScreen race={racePastRan} initialSheet="correct" />
        </CadenceFrame>
    ),
};

const add = (node: ReactNode) => (
    <CadenceFrame>
        {behind}
        {node}
    </CadenceFrame>
);
export const AjouterVide: Story = { name: 'Ajouter par lien — vide', render: () => add(<AddByUrlDialog open url="" state="idle" result={null} />) };
export const AjouterAnalyse: Story = {
    name: 'Ajouter par lien — analyse',
    render: () => add(<AddByUrlDialog open url={extracted.url} state="analysing" result={null} />),
};
export const AjouterResultat: Story = {
    name: 'Ajouter par lien — résultat',
    render: () => add(<AddByUrlDialog open url={extracted.url} state="done" result={extracted} />),
};
export const AjouterDoublon: Story = {
    name: 'Ajouter par lien — déjà connue',
    render: () => add(<AddByUrlDialog open url={extracted.url} state="done" result={extractedDuplicate} />),
};
export const AjouterEchec: Story = {
    name: 'Ajouter par lien — échec',
    render: () => add(<AddByUrlDialog open url="https://example.org/blog" state="failed" result={null} />),
};
