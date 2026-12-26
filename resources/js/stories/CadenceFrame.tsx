import type { ReactNode } from 'react';
import { CalendarDays, Dumbbell, LayoutDashboard, Lightbulb, Mountain, Plus, TrendingUp, User } from 'lucide-react';
import { BrandMark } from '@/components/BrandMark';

/**
 * Storybook-only stand-in for AppLayout's chrome (AppLayout reads Inertia's
 * usePage, which Storybook has no server for), as seen on the phone: the top
 * bar (Course / Muscu, + Activité, account) and the bottom tab bar, with the
 * new "Courses" tab. The screen in between gets the remaining height.
 */
/**
 * Proposed tab bar: five tabs (Cocooning's limit, ~78 px each on an iPhone 15).
 * Allures moves into Programme, Forme into Progrès.
 */
const NAV = [
    { label: 'Accueil', icon: LayoutDashboard },
    { label: 'Programme', icon: CalendarDays },
    { label: 'Courses', icon: Mountain },
    { label: 'Progrès', icon: TrendingUp },
    { label: 'Coach', icon: Lightbulb },
];

export function CadenceFrame({ active = 'Courses', bare = false, children }: { active?: string; bare?: boolean; children: ReactNode }) {
    return (
        <div className="flex h-dvh flex-col overflow-hidden text-neutral-900">
            {!bare && (
                <header
                    className="z-30 shrink-0 border-b border-neutral-200/80 bg-white/90 backdrop-blur-lg"
                    style={{ paddingTop: 'env(safe-area-inset-top)' }}
                >
                    <div className="flex h-14 items-center gap-2 px-4">
                        <div className="flex shrink-0 items-center rounded-full border border-neutral-200 bg-neutral-100 p-0.5 text-sm font-semibold">
                            <span className="flex items-center gap-1.5 rounded-full bg-brand-500 px-3 py-1.5 text-white shadow-sm shadow-brand-500/30">
                                <BrandMark className="h-4 w-auto" /> Course
                            </span>
                            <span className="flex items-center gap-1.5 px-3 py-1.5 text-neutral-500">
                                <Dumbbell size={15} /> Muscu
                            </span>
                        </div>
                        <span className="ml-auto flex h-9 w-9 items-center justify-center rounded-full bg-gradient-to-br from-brand-500 to-brand-600 text-white">
                            <Plus size={18} />
                        </span>
                        <span className="flex h-9 w-9 items-center justify-center rounded-full border border-neutral-200 bg-white text-neutral-500">
                            <User size={16} />
                        </span>
                    </div>
                </header>
            )}
            <main className="relative min-h-0 flex-1">{children}</main>
            <nav className="z-30 flex shrink-0 border-t border-neutral-200 bg-white/95 backdrop-blur" style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}>
                {NAV.map(({ label, icon: Icon }) => {
                    const on = label === active;
                    return (
                        <span
                            key={label}
                            className={`flex min-w-0 flex-1 cursor-pointer flex-col items-center gap-1 py-2 text-[11px] ${on ? 'font-bold text-brand-600' : 'font-medium text-neutral-400'}`}
                        >
                            <span className={`flex h-8 w-12 items-center justify-center rounded-full ${on ? 'bg-brand-50' : ''}`}>
                                <Icon size={20} />
                            </span>
                            <span className="max-w-full truncate">{label}</span>
                        </span>
                    );
                })}
            </nav>
        </div>
    );
}
