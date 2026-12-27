import { ExternalLink } from 'lucide-react';

export interface DiscoveredRace {
    name: string;
    date: string;
    city: string;
    department: string;
    officialUrl: string | null;
    reason: string;
}

const day = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });

/** Races found by discovery whose official site could not be read: add them with "Ajouter par lien". Pure. */
export function ToAddByHand({ races }: { races: DiscoveredRace[] }) {
    if (races.length === 0) return null;
    return (
        <section>
            <h2 className="mb-1 text-sm font-bold text-neutral-800">À ajouter à la main · {races.length}</h2>
            <p className="mb-2 text-xs text-neutral-500">
                Repérées, mais leur site officiel ne se lit pas automatiquement : ajoute-les avec « Ajouter par lien ».
            </p>
            <ul className="max-h-80 divide-y divide-neutral-100 overflow-y-auto rounded-2xl border border-neutral-200 bg-white">
                {races.map((r) => (
                    <li key={`${r.name}-${r.date}`} className="flex items-center gap-3 px-3 py-2.5">
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-sm font-semibold text-neutral-900">{r.name}</p>
                            <p className="truncate text-xs text-neutral-500">
                                {day(r.date)} · {r.city} ({r.department}) · {r.reason}
                            </p>
                        </div>
                        {r.officialUrl && (
                            <a
                                href={r.officialUrl}
                                target="_blank"
                                rel="noreferrer"
                                className="flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-full border border-neutral-200 text-neutral-600"
                                aria-label={`Site officiel de ${r.name}`}
                            >
                                <ExternalLink size={15} />
                            </a>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}
