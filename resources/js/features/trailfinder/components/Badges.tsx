import { CalendarClock, CircleCheck, CircleSlash, CircleHelp, Flag, Lock, Target, Users } from 'lucide-react';
import type { ComponentType } from 'react';
import { KIND_LABEL, REGISTRATION_LABEL } from '../domain/format';
import type { RaceKind, RegistrationStatus } from '../domain/types';

const BASE = 'inline-flex w-fit shrink-0 items-center gap-1 whitespace-nowrap rounded-md border px-2 py-0.5 text-xs font-medium';

const KIND_TONE: Record<RaceKind, string> = {
    ROAD: 'border-sky-200 bg-sky-50 text-sky-700',
    TRAIL: 'border-brand-200 bg-brand-50 text-brand-700',
    ULTRA: 'border-violet-200 bg-violet-50 text-violet-700',
    CROSS: 'border-amber-200 bg-amber-50 text-amber-700',
};

/** Race type as a tinted outline badge (Route / Trail / Ultra / Cross). */
export function RaceKindBadge({ kind }: { kind: RaceKind }) {
    return <span className={`${BASE} ${KIND_TONE[kind]}`}>{KIND_LABEL[kind]}</span>;
}

const REG: Record<RegistrationStatus, { tone: string; icon: ComponentType<{ size?: number }> }> = {
    OPEN: {
        tone: 'border-emerald-200 bg-emerald-50 text-emerald-700',
        icon: CircleCheck,
    },
    NOT_OPEN: {
        tone: 'border-sky-200 bg-sky-50 text-sky-700',
        icon: CalendarClock,
    },
    CLOSED: {
        tone: 'border-neutral-200 bg-neutral-50 text-neutral-500',
        icon: CircleSlash,
    },
    FULL: { tone: 'border-rose-200 bg-rose-50 text-rose-700', icon: Users },
    UNKNOWN: {
        tone: 'border-neutral-200 bg-white text-neutral-400',
        icon: CircleHelp,
    },
};

/** Registration status of an edition, with its icon. */
export function RegistrationBadge({ status, compact = false }: { status: RegistrationStatus; compact?: boolean }) {
    const { tone, icon: Icon } = REG[status];
    const label = compact ? REGISTRATION_LABEL[status].replace('Inscriptions ', '') : REGISTRATION_LABEL[status];
    return (
        <span className={`${BASE} ${tone}`}>
            <Icon size={12} />
            {label.charAt(0).toUpperCase() + label.slice(1)}
        </span>
    );
}

/** "Mon objectif" — the athlete already trains for this race. */
export function TargetedBadge() {
    return (
        <span className={`${BASE} border-brand-300 bg-brand-500 text-white`}>
            <Target size={12} /> Mon objectif
        </span>
    );
}

/** "Faite" — the athlete ran this race (a GPX is attached). */
export function ParticipatedBadge() {
    return (
        <span className={`${BASE} border-amber-200 bg-amber-50 text-amber-700`}>
            <Flag size={12} /> Faite
        </span>
    );
}

/** A field corrected by hand: the nightly sync will not overwrite it. */
export function LockedHint({ label = 'Corrigé à la main' }: { label?: string }) {
    return (
        <span className="inline-flex items-center gap-1 text-[11px] font-medium text-neutral-400" title="La synchro ne modifiera plus ce champ">
            <Lock size={11} /> {label}
        </span>
    );
}
