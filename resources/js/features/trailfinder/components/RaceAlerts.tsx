import { BellRing, X } from 'lucide-react';

export interface RaceAlert {
    id: string;
    kind: 'REGISTRATION_OPENED' | 'REGISTRATION_CLOSED' | 'RACE_SOON';
    raceId: string;
    date: string;
    raceName: string;
    city: string;
}

const LABEL: Record<RaceAlert['kind'], string> = {
    REGISTRATION_OPENED: 'Inscriptions ouvertes',
    REGISTRATION_CLOSED: 'Inscriptions closes',
    RACE_SOON: 'Dans moins de 3 semaines',
};

const day = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' });

/** The unseen alerts of the races the athlete follows: opening the race marks it seen. */
export function RaceAlerts({ alerts, onOpen, onDismiss }: { alerts: RaceAlert[]; onOpen?: (a: RaceAlert) => void; onDismiss?: (a: RaceAlert) => void }) {
    if (alerts.length === 0) return null;
    return (
        <ul className="space-y-1.5" aria-label="Alertes des courses suivies">
            {alerts.map((a) => (
                <li key={a.id} className="flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50/60 py-1.5 pl-3 pr-1.5">
                    <BellRing size={15} className="shrink-0 text-rose-500" />
                    <button onClick={() => onOpen?.(a)} className="min-w-0 flex-1 cursor-pointer text-left">
                        <span className="block text-[13px] font-semibold text-rose-700">{LABEL[a.kind]}</span>
                        <span className="block truncate text-xs text-neutral-600">
                            {a.raceName} · {a.city} · {day(a.date)}
                        </span>
                    </button>
                    <button onClick={() => onDismiss?.(a)} className="cursor-pointer p-1.5 text-neutral-400 hover:text-neutral-700" aria-label="J'ai vu">
                        <X size={15} />
                    </button>
                </li>
            ))}
        </ul>
    );
}
