import type { Meta, StoryObj } from '@storybook/react-vite';
import { CadenceFrame } from '@/stories/CadenceFrame';
import type { RacePlanData } from '../domain';
import { RaceDayScreen } from '../RaceDayScreen';
import { raceDayOf } from '../raceDay';
import { useRacePlanEditor } from '../useRacePlanEditor';
import { planCustomised } from './fixtures';

function Screen({ plan, exportSheet = null }: { plan: RacePlanData; exportSheet?: 'wallpaper' | 'wristband' | null }) {
    const editor = useRacePlanEditor(plan);
    return <RaceDayScreen data={raceDayOf(plan, editor)} onBack={() => undefined} initialExport={exportSheet} />;
}

const meta: Meta<typeof Screen> = {
    title: 'Entraînement/Plan de course/2. Jour J',
    component: Screen,
    render: (args) => (
        <CadenceFrame active="Programme" bare>
            <Screen {...args} />
        </CadenceFrame>
    ),
    args: { plan: planCustomised },
};
export default meta;
type Story = StoryObj<typeof Screen>;

/** Le plan sur la ligne de départ : gros chiffres, 3 consignes, sections, heures réelles. */
export const JourJ: Story = {};

/** Fond d'écran de verrouillage à enregistrer. */
export const FondDEcran: Story = { args: { exportSheet: 'wallpaper' } };

/** Bracelet d'allure à imprimer : km et temps de passage, gels marqués ⚡. */
export const BraceletDAllure: Story = { args: { exportSheet: 'wristband' } };
