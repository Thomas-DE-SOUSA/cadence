import type { Meta, StoryObj } from '@storybook/react-vite';
import { useState } from 'react';
import { CadenceFrame } from '@/stories/CadenceFrame';
import type { RacePlanData } from '../domain';
import { RaceDayScreen } from '../RaceDayScreen';
import { raceDayOf } from '../raceDay';
import { RacePlanScreen } from '../RacePlanScreen';
import { type PlanSheet, type PlanTab, type PlanView, useRacePlanEditor } from '../useRacePlanEditor';
import { planAmbitious, planCautious, planCustomised, planMuddy, planNoData, planNoGpx, planStValentin } from './fixtures';

/** The screens wired to the real editing hook: everything is clickable, nothing is saved. */
function Screen({
    plan,
    sheet = null,
    view = 'km',
    tab = 'pace',
    raceDay = false,
    exportSheet = null,
}: {
    plan: RacePlanData;
    sheet?: PlanSheet;
    view?: PlanView;
    tab?: PlanTab;
    raceDay?: boolean;
    exportSheet?: 'wallpaper' | 'wristband' | null;
}) {
    const editor = useRacePlanEditor(plan, { sheet, view, tab });
    const [onRaceDay, setRaceDay] = useState(raceDay);
    if (onRaceDay) return <RaceDayScreen data={raceDayOf(plan, editor)} onBack={() => setRaceDay(false)} initialExport={exportSheet} />;
    return <RacePlanScreen plan={plan} editor={editor} onSave={() => undefined} onBack={() => undefined} onRaceDay={() => setRaceDay(true)} />;
}

const meta: Meta<typeof Screen> = {
    title: 'Entraînement/Plan de course/1. Plan',
    component: Screen,
    render: (args) => (
        <CadenceFrame active="Programme">
            <Screen {...args} />
        </CadenceFrame>
    ),
    args: { plan: planStValentin },
};
export default meta;
type Story = StoryObj<typeof Screen>;

/** Onglet Allures : profil, plan km par km (allure à plat + FC), carte. Touche un km, le chrono, « + Repère », « Mode Jour J ». */
export const Plan: Story = {};

/** Onglet Forme : réaliste aujourd'hui, évolution, séances clés, scénarios. */
export const OngletForme: Story = { args: { tab: 'form' } };

/** Onglet Nutrition : gels placés automatiquement. */
export const OngletNutrition: Story = { args: { tab: 'nutrition' } };

/** Onglet Météo : prévisions, terrain, vent. */
export const OngletMeteo: Story = { args: { tab: 'weather' } };

/** Vue par sections : côtes et ravitos. */
export const Sections: Story = { args: { view: 'sections' } };

/** Vue par tranches de 5 km. */
export const Par5Km: Story = { args: { view: '5km' } };

/** Objectif plus rapide que la forme actuelle : proposition « Viser 2:15 ». */
export const ObjectifAmbitieux: Story = { args: { plan: planAmbitious, tab: 'form' } };

/** Objectif prudent : on peut viser plus vite. */
export const ObjectifPrudent: Story = { args: { plan: planCautious, tab: 'form' } };

/** Pluie annoncée, très boueux et venteux : même effort ≈ 2:27, le plan est recalculé. */
export const ConditionsBoueuses: Story = { args: { plan: planMuddy, tab: 'weather' } };

/** Départ fixé à 5:15, côte du km 23 fixée à 6:00 (orange), 2 ravitos, un point de vigilance, gels automatiques. */
export const AlluresFixeesEtReperes: Story = { args: { plan: planCustomised } };

/** Feuille « Chrono visé ». */
export const ModifierLeChrono: Story = { args: { sheet: { kind: 'target' } } };

/** Feuille d'un km : la côte du km 23. Change l'allure et vois l'effet sur les autres km. */
export const FixerUnKm: Story = { args: { sheet: { kind: 'slice', fromMeters: 22_000 } } };

/** Feuille « Nouveau repère ». */
export const AjouterUnRepere: Story = { args: { sheet: { kind: 'marker', marker: null, atMeters: 13_000 } } };

/** Feuille « Heure de départ ». */
export const HeureDeDepart: Story = { args: { sheet: { kind: 'start' }, tab: 'form' } };

/** Feuille « Nutrition » : fréquence des gels. */
export const ReglerLaNutrition: Story = { args: { sheet: { kind: 'nutrition' }, tab: 'nutrition' } };

/** Pas assez de sorties récentes, pas de FC max, pas d'heure de départ ni de météo. */
export const SansDonnees: Story = { args: { plan: planNoData } };

/** Course sans GPX : effort régulier, pas de carte. */
export const SansGpx: Story = { args: { plan: planNoGpx } };
