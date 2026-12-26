import type { Meta, StoryObj } from '@storybook/react-vite';
import { CadenceFrame } from '@/stories/CadenceFrame';
import { AMBON, criteria, PARIS, parisCriteria, racesAroundAmbon, racesAroundParis as racesAroundParisList, racesWithPast, trailCriteria } from './fixtures';
import { SearchScreen, TrailfinderApp } from './screens';

const meta: Meta<typeof SearchScreen> = {
    title: 'Trailfinder/1. Recherche',
    component: SearchScreen,
    render: (args) => (
        <CadenceFrame>
            <SearchScreen {...args} />
        </CadenceFrame>
    ),
    args: { initial: criteria, all: racesWithPast, origin: AMBON },
};
export default meta;
type Story = StoryObj<typeof SearchScreen>;

/** Tout le parcours au doigt : touche une course, reviens, ouvre les sources (↻), ajoute par lien (+), filtre. */
export const ParcoursComplet: Story = {
    name: '★ Parcours complet',
    render: (args) => (
        <CadenceFrame>
            <TrailfinderApp initial={args.initial} all={args.all} origin={args.origin} />
        </CadenceFrame>
    ),
};

/** Autour d'Ambon, 40 km, à partir du 1er janvier. */
export const Liste: Story = {};

/** La carte : touche un point pour voir la course en bas. */
export const Carte: Story = { args: { initialMode: 'map', initialSelectedId: 'ed-2-2027' } };

/** La feuille « Filtres ». */
export const Filtres: Story = { args: { initialFiltersOpen: true } };

/** Trails de 20 à 45 km : chaque filtre en puce, retirée d'un appui. */
export const TrailsLongs: Story = { args: { initial: trailCriteria } };

/** Avec les courses passées (grisées), dont celles que j'ai faites. */
export const AvecPassees: Story = { args: { initial: { ...criteria, from: null, includePast: true } } };

/** Autour de Paris 15e (30 km). */
export const AutourDeParis: Story = { args: { initial: parisCriteria, all: racesAroundParisList, origin: PARIS } };

/** Aucun résultat. */
export const Vide: Story = { args: { initial: { ...criteria, query: 'zzz' }, all: racesAroundAmbon } };
