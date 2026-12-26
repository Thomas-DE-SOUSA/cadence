import {
    CalendarCheck,
    CalendarDays,
    Dumbbell,
    LayoutDashboard,
    Lightbulb,
    Mountain,
    Scale,
    Sparkles,
    TrendingUp,
    Utensils,
    type LucideIcon,
} from 'lucide-react';

export interface NavItem {
    label: string;
    href: string;
    icon: LucideIcon;
    /** Sibling pages grouped under this tab, shown as a sub-nav on top of the page. */
    sections?: { label: string; href: string }[];
}

// Profile is reached via the athlete chip in the top bar, so it stays out of the
// main nav to keep the (mobile) bar uncluttered. Strength is reached via the world
// switch in the top bar, not the nav — two worlds, one uncluttered bar each.
// Five tabs at most on the phone (decided 2026-12-26): Forme lives under Progrès,
// Allures under Programme, as sub-sections.
export const navItems: NavItem[] = [
    { label: 'Accueil', href: '/', icon: LayoutDashboard },
    {
        label: 'Programme',
        href: '/program',
        icon: CalendarDays,
        sections: [
            { label: 'Programmes', href: '/program' },
            { label: 'Allures', href: '/paces' },
        ],
    },
    { label: 'Courses', href: '/races', icon: Mountain },
    {
        label: 'Progrès',
        href: '/progression',
        icon: TrendingUp,
        sections: [
            { label: 'Progression', href: '/progression' },
            { label: 'Forme', href: '/fitness' },
        ],
    },
    { label: 'Coach', href: '/advice', icon: Lightbulb },
];

// The Strength world's own nav: the agenda (place sessions on days), the session
// templates library, and the strength progression.
export const strengthNavItems: NavItem[] = [
    { label: 'Agenda', href: '/strength', icon: CalendarCheck },
    { label: 'Séances', href: '/strength/sessions', icon: Dumbbell },
    { label: 'Progression', href: '/strength/progression', icon: TrendingUp },
    { label: 'Poids', href: '/strength/weight', icon: Scale },
    { label: 'Nutrition', href: '/strength/nutrition', icon: Utensils },
    { label: 'Bilan', href: '/strength/review', icon: Sparkles },
];
