import type { Meta, StoryObj } from '@storybook/react-vite';
import { CadenceFrame } from '@/stories/CadenceFrame';
import { SourcesScreen } from './screens';

const meta: Meta<typeof SourcesScreen> = {
    title: 'Trailfinder/4. Sources & synchro',
    component: SourcesScreen,
    render: (args) => (
        <CadenceFrame>
            <SourcesScreen {...args} />
        </CadenceFrame>
    ),
};
export default meta;
type Story = StoryObj<typeof SourcesScreen>;

/** Après la synchro de la nuit. Appuie sur « Synchroniser maintenant ». */
export const Normal: Story = {};

/** Synchro manuelle en cours. */
export const SynchroEnCours: Story = { args: { syncing: true } };
