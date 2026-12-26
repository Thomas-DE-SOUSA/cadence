import type { Meta, StoryObj } from '@storybook/react-vite';
import { CadenceFrame } from '@/stories/CadenceFrame';
import { racePastNotRan, racePastRan, raceNoTrack, raceTargeted, raceUpcoming } from './fixtures';
import { DetailScreen } from './screens';

const meta: Meta<typeof DetailScreen> = {
    title: 'Trailfinder/2. Fiche course',
    component: DetailScreen,
    render: (args) => (
        <CadenceFrame>
            <DetailScreen {...args} />
        </CadenceFrame>
    ),
    args: { race: raceUpcoming },
};
export default meta;
type Story = StoryObj<typeof DetailScreen>;

/** Édition à venir, inscriptions ouvertes. Fais défiler : épreuves, dénivelé, éditions, sources. */
export const AVenir: Story = {};

/** Déjà mon objectif. */
export const DejaMonObjectif: Story = { args: { race: raceTargeted } };

/** 2026, que j'ai courue : mon GPX (orange) sur le tracé officiel, mon temps. */
export const PasseeCourue: Story = { args: { race: racePastRan, eventId: 'v28' } };

/** Édition passée à compléter : « J'y ai participé ». */
export const PasseeACompleter: Story = { args: { race: racePastNotRan } };

/** Épreuve sans tracé. */
export const SansTrace: Story = { args: { race: raceNoTrack, eventId: 'v28' } };
