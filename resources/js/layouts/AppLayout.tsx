import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { ChevronDown, Dumbbell, LogOut, Palette, Plus, User as UserIcon } from 'lucide-react';
import { Toaster, toast } from 'sonner';
import { strengthNavItems, navItems, type NavItem } from '@/lib/nav';
import { BrandMark } from '@/components/BrandMark';
import { ThemePicker } from '@/components/ThemePicker';

interface AthleteSummary {
    name: string;
    initial: string;
    raceName: string | null;
    raceDaysLeft: number | null;
}

interface AuthUser {
    name: string;
    email: string;
    initial: string;
}

function AccountMenu({ user, athlete, onOpenTheme }: { user: AuthUser | null; athlete: AthleteSummary | null; onOpenTheme: () => void }) {
    const [open, setOpen] = useState(false);
    const ref = useRef<HTMLDivElement>(null);
    const initial = user?.initial ?? athlete?.initial ?? '?';
    const name = user?.name || athlete?.name || 'Mon compte';

    useEffect(() => {
        if (!open) return;
        const onClick = (e: MouseEvent) => {
            if (ref.current && !ref.current.contains(e.target as Node)) setOpen(false);
        };
        document.addEventListener('mousedown', onClick);
        return () => document.removeEventListener('mousedown', onClick);
    }, [open]);

    return (
        <div className="relative" ref={ref}>
            <button
                type="button"
                onClick={() => setOpen((v) => !v)}
                className="flex items-center gap-2 rounded-full border border-neutral-200 bg-white py-1 pl-1 pr-1 shadow-sm transition-colors hover:border-brand-200 hover:bg-brand-50/40 lg:pr-2"
                title={name}
            >
                <span className="flex h-8 w-8 items-center justify-center rounded-full bg-gradient-to-br from-neutral-700 to-neutral-900 text-xs font-bold text-white">
                    {initial}
                </span>
                <span className="hidden max-w-[8rem] truncate text-sm font-semibold text-neutral-700 lg:inline">{name}</span>
                <ChevronDown size={15} className={`hidden text-neutral-400 transition-transform lg:block ${open ? 'rotate-180' : ''}`} />
            </button>

            {open && (
                <div className="absolute right-0 top-full z-40 mt-2 w-60 overflow-hidden rounded-2xl border border-neutral-200 bg-white shadow-xl shadow-neutral-300/40">
                    <div className="border-b border-neutral-100 px-4 py-3">
                        <p className="truncate text-sm font-bold text-neutral-900">{name}</p>
                        {user?.email && <p className="truncate text-xs text-neutral-400">{user.email}</p>}
                    </div>
                    <Link
                        href="/profile"
                        onClick={() => setOpen(false)}
                        className="flex items-center gap-2.5 px-4 py-2.5 text-sm font-medium text-neutral-700 transition-colors hover:bg-neutral-50"
                    >
                        <UserIcon size={16} className="text-neutral-400" /> Profil
                    </Link>
                    <button
                        type="button"
                        onClick={() => {
                            setOpen(false);
                            onOpenTheme();
                        }}
                        className="flex w-full items-center gap-2.5 px-4 py-2.5 text-left text-sm font-medium text-neutral-700 transition-colors hover:bg-neutral-50"
                    >
                        <Palette size={16} className="text-neutral-400" /> Thème
                    </button>
                    <button
                        type="button"
                        onClick={() => {
                            setOpen(false);
                            router.post('/logout');
                        }}
                        className="flex w-full items-center gap-2.5 border-t border-neutral-100 px-4 py-2.5 text-left text-sm font-medium text-red-600 transition-colors hover:bg-red-50"
                    >
                        <LogOut size={16} /> Déconnexion
                    </button>
                </div>
            )}
        </div>
    );
}

/**
 * The active nav item is the LONGEST href that matches the path, so a parent
 * route (e.g. "/strength") doesn't stay highlighted on a child ("/strength/sessions").
 */
function activeHref(path: string, items: NavItem[]): string {
    const matches = (href: string) => (href === '/' ? path === '/' : path === href || path.startsWith(href + '/'));
    let best = '';
    let bestLength = 0;
    for (const { href, sections = [] } of items) {
        for (const candidate of [href, ...sections.map((s) => s.href)]) {
            if (matches(candidate) && candidate.length > bestLength) {
                best = href;
                bestLength = candidate.length;
            }
        }
    }
    return best;
}

/**
 * @param fullBleed the page fills the space between the bars itself (phone-first
 *        screens with their own scroll, e.g. Courses) — no padding, no page scroll.
 */
export function AppLayout({ children, fullBleed = false }: { children: ReactNode; fullBleed?: boolean }) {
    const page = usePage();
    const path = page.url.split('?')[0];
    const flashProps = page.props.flash as { status?: string; error?: string } | undefined;
    const flash = flashProps?.status;
    const flashError = flashProps?.error;
    const athlete = page.props.topbar as AthleteSummary | null;
    const user = (page.props.auth as { user?: AuthUser | null } | undefined)?.user ?? null;
    // Unseen alerts of followed races: a dot on the "Courses" tab.
    const raceAlerts = (page.props.raceAlerts as number | undefined) ?? 0;
    const dot = (href: string) =>
        href === '/races' && raceAlerts > 0 ? (
            <span aria-label={`${raceAlerts} alerte(s)`} className="absolute right-1.5 top-1 h-2 w-2 rounded-full bg-rose-500" />
        ) : null;
    const [themeOpen, setThemeOpen] = useState(false);

    // Two worlds: the running side (Cadence, green) and the strength side
    // (orange). The world is derived from the URL; switching is a tap in
    // the top bar — no extra nav clutter. The `mode-strength` class remaps the
    // brand palette to orange for the whole chrome.
    const mode: 'run' | 'strength' = path.startsWith('/strength') ? 'strength' : 'run';
    const nav = mode === 'strength' ? strengthNavItems : navItems;
    const activeNav = activeHref(path, nav);
    const sections = nav.find((n) => n.href === activeNav)?.sections ?? [];
    const addAction = mode === 'strength' ? { href: '/strength/sessions/new', label: 'Séance' } : { href: '/activities/new', label: 'Activité' };
    // Editor screens (template editor, "do the session") have their own sticky
    // action bar, so the mobile tab bar is suppressed there.
    const isSessionEditor = path.startsWith('/strength/sessions/') || path.startsWith('/strength/schedule/');

    useEffect(() => {
        if (flash) {
            toast.success(flash);
        }
    }, [flash]);

    useEffect(() => {
        if (flashError) {
            toast.error(flashError);
        }
    }, [flashError]);

    const raceChip = athlete?.raceDaysLeft !== null && athlete?.raceDaysLeft !== undefined && athlete.raceDaysLeft >= 0 ? `J-${athlete.raceDaysLeft}` : null;

    return (
        <div className={`min-h-screen text-neutral-900${mode === 'strength' ? ' mode-strength' : ''}`}>
            {/* Top navigation bar */}
            <header className="fixed inset-x-0 top-0 z-30 border-b border-neutral-200/80 bg-white/85 shadow-[0_1px_2px_rgba(16,16,20,0.04),0_8px_24px_-12px_rgba(16,16,20,0.12)] backdrop-blur-lg">
                <div className="mx-auto flex h-16 max-w-7xl items-center gap-3 px-4 md:px-8">
                    {/* World selector — always-visible segmented toggle; active tab in its world colour */}
                    <div className="flex shrink-0 items-center rounded-full border border-neutral-200 bg-neutral-100 p-0.5 text-sm font-semibold">
                        <Link
                            href="/"
                            className={`flex items-center gap-1.5 rounded-full px-3.5 py-1.5 transition-colors ${
                                mode === 'run' ? 'bg-brand-500 text-white shadow-sm shadow-brand-500/30' : 'text-neutral-500 hover:text-neutral-800'
                            }`}
                        >
                            <BrandMark className="h-4 w-auto" /> Course
                        </Link>
                        <Link
                            href="/strength"
                            className={`flex items-center gap-1.5 rounded-full px-3.5 py-1.5 transition-colors ${
                                mode === 'strength' ? 'bg-brand-500 text-white shadow-sm shadow-brand-500/30' : 'text-neutral-500 hover:text-neutral-800'
                            }`}
                        >
                            <Dumbbell size={15} /> Muscu
                        </Link>
                    </div>

                    {/* Primary nav (desktop) */}
                    <nav className="ml-2 hidden flex-1 items-center gap-1 md:flex">
                        {nav.map(({ href, label, icon: Icon }) => {
                            const active = href === activeNav;
                            return (
                                <Link
                                    key={href}
                                    href={href}
                                    className={`group relative flex items-center gap-2 rounded-full px-3.5 py-2 text-sm transition-all ${
                                        active
                                            ? 'bg-brand-50 font-semibold text-brand-600 shadow-sm shadow-brand-500/10 ring-1 ring-brand-200/70'
                                            : 'font-medium text-neutral-500 hover:bg-neutral-100 hover:text-neutral-900'
                                    }`}
                                >
                                    <Icon size={17} className={active ? 'text-brand-500' : 'text-neutral-400 group-hover:text-neutral-600'} />
                                    <span className="hidden whitespace-nowrap lg:inline">{label}</span>
                                    {dot(href)}
                                </Link>
                            );
                        })}
                    </nav>

                    {/* Right cluster */}
                    <div className="ml-auto flex items-center gap-2 md:ml-0">
                        {raceChip && (
                            <span className="hidden shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border border-neutral-200 bg-white px-3 py-1.5 text-xs font-semibold text-neutral-700 shadow-sm lg:flex">
                                <span className="h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500" />
                                {raceChip}
                                {athlete?.raceName && <span className="text-neutral-400">· {athlete.raceName}</span>}
                            </span>
                        )}
                        <Link
                            href={addAction.href}
                            className="flex items-center gap-1.5 rounded-full bg-gradient-to-br from-brand-500 to-brand-600 px-3.5 py-2 text-sm font-semibold text-white shadow-md shadow-brand-500/25 transition-transform hover:-translate-y-0.5 hover:shadow-lg hover:shadow-brand-500/30"
                        >
                            <Plus size={17} />
                            <span className="hidden sm:inline">{addAction.label}</span>
                        </Link>
                        <AccountMenu user={user} athlete={athlete} onOpenTheme={() => setThemeOpen(true)} />
                    </div>
                </div>
            </header>

            {/* Mobile bottom tab bar — suppressed only on the session editor
                (it has its own sticky action bar). */}
            {nav.length > 0 && !isSessionEditor && (
                <nav
                    className="fixed inset-x-0 bottom-0 z-30 flex border-t border-neutral-200 bg-white/95 backdrop-blur md:hidden"
                    style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}
                >
                    {nav.map(({ href, label, icon: Icon }) => {
                        const active = href === activeNav;
                        return (
                            <Link
                                key={href}
                                href={href}
                                className={`relative flex min-w-0 flex-1 flex-col items-center gap-0.5 py-2 text-[10px] font-medium transition-colors ${
                                    active ? 'text-brand-600' : 'text-neutral-400'
                                }`}
                            >
                                <Icon size={20} className="shrink-0" />
                                <span className="max-w-full truncate">{label.split(' ')[0]}</span>
                                {dot(href)}
                            </Link>
                        );
                    })}
                </nav>
            )}

            {/* Content */}
            {fullBleed ? (
                <main className="fixed inset-x-0 bottom-[calc(57px+env(safe-area-inset-bottom))] top-16 md:bottom-0">
                    <div className="relative mx-auto h-full max-w-xl md:border-x md:border-neutral-200">{children}</div>
                </main>
            ) : (
                <main className="px-4 pb-24 pt-24 sm:px-6 md:px-8 md:pb-14 lg:px-10">
                    <div className="mx-auto max-w-7xl">
                        {sections.length > 1 && (
                            <div className="mb-5 inline-flex rounded-full border border-neutral-200 bg-white p-1 text-sm font-semibold">
                                {sections.map((s) => (
                                    <Link
                                        key={s.href}
                                        href={s.href}
                                        className={`cursor-pointer rounded-full px-4 py-1.5 transition-colors ${
                                            path === s.href || path.startsWith(s.href + '/')
                                                ? 'bg-brand-500 text-white'
                                                : 'text-neutral-500 hover:text-neutral-800'
                                        }`}
                                    >
                                        {s.label}
                                    </Link>
                                ))}
                            </div>
                        )}
                        {children}
                    </div>
                </main>
            )}

            <ThemePicker open={themeOpen} onClose={() => setThemeOpen(false)} />

            <Toaster position="bottom-right" richColors closeButton theme="light" />
        </div>
    );
}
