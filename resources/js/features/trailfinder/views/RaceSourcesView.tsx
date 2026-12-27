import { ArrowLeft, CircleAlert, CircleCheck, LoaderCircle, MapPinned, MoonStar, Plus, RefreshCw, TriangleAlert, X } from 'lucide-react';
import type { ComponentType } from 'react';
import { Stat, StatRow } from '@/components/ui/Stat';
import { type DiscoveredRace, ToAddByHand } from '../components/ToAddByHand';
import { formatAgo, SYNC_STATE_LABEL } from '../domain/format';
import type { SourceStatus, SyncRunRow, SyncState } from '../domain/types';

export interface RaceSourcesViewProps {
    /** Admins: races discovered but not readable automatically. */
    toAddByHand?: DiscoveredRace[];
    now: string;
    sources: SourceStatus[];
    runs: SyncRunRow[];
    zones: string[];
    stats: { races: number; upcoming: number; withTrack: number };
    nextRunLabel: string;
    syncing: boolean;
    onBack?: () => void;
    onSyncNow?: () => void;
    onToggleSource?: (key: string, enabled: boolean) => void;
    onRemoveZone?: (zone: string) => void;
    onAddZone?: () => void;
}

const STATE: Record<SyncState, { tone: string; icon: ComponentType<{ size?: number; className?: string }> }> = {
    OK: { tone: 'border-emerald-200 bg-emerald-50 text-emerald-700', icon: CircleCheck },
    WARNING: { tone: 'border-amber-200 bg-amber-50 text-amber-700', icon: TriangleAlert },
    ERROR: { tone: 'border-rose-200 bg-rose-50 text-rose-700', icon: CircleAlert },
    RUNNING: { tone: 'border-sky-200 bg-sky-50 text-sky-700', icon: LoaderCircle },
    NEVER: { tone: 'border-neutral-200 bg-neutral-50 text-neutral-500', icon: MoonStar },
};

function StateBadge({ state }: { state: SyncState }) {
    const { tone, icon: Icon } = STATE[state];
    return (
        <span className={`inline-flex w-fit shrink-0 items-center gap-1 rounded-md border px-2 py-0.5 text-xs font-medium ${tone}`}>
            <Icon size={12} className={state === 'RUNNING' ? 'animate-spin' : ''} /> {SYNC_STATE_LABEL[state]}
        </span>
    );
}

function Toggle({ on, onChange, label }: { on: boolean; onChange?: () => void; label: string }) {
    return (
        <button
            role="switch"
            aria-checked={on}
            aria-label={label}
            onClick={onChange}
            className={`relative h-7 w-12 shrink-0 rounded-full transition-colors ${on ? 'bg-brand-500' : 'bg-neutral-200'}`}
        >
            <span className={`absolute top-0.5 h-6 w-6 rounded-full bg-white shadow transition-all ${on ? 'left-[22px]' : 'left-0.5'}`} />
        </button>
    );
}

/** "Sources & synchro" on the phone: big sync button, regions, one card per source, the last runs. */
export function RaceSourcesView(p: RaceSourcesViewProps) {
    const now = new Date(p.now);
    return (
        <div className="h-full overflow-y-auto">
            <div className="space-y-5 px-4 pb-8 pt-3">
                <div className="flex items-center gap-2">
                    <button
                        onClick={p.onBack}
                        className="-ml-1 flex h-10 w-10 items-center justify-center rounded-full text-neutral-700"
                        aria-label="Retour aux courses"
                    >
                        <ArrowLeft size={20} />
                    </button>
                    <h1 className="text-[22px] font-extrabold tracking-tight">Sources & synchro</h1>
                </div>

                {p.onSyncNow && (
                    <button
                        onClick={p.onSyncNow}
                        disabled={p.syncing}
                        className="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-brand-500 text-base font-bold text-white shadow-md shadow-brand-500/25 disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        <RefreshCw size={18} className={p.syncing ? 'animate-spin' : ''} /> {p.syncing ? 'Synchro en cours…' : 'Synchroniser maintenant'}
                    </button>
                )}
                {!p.onSyncNow && p.syncing && (
                    <p className="flex items-center justify-center gap-2 text-sm font-semibold text-sky-700">
                        <RefreshCw size={15} className="animate-spin" /> Synchro en cours…
                    </p>
                )}
                <p className={`text-center text-xs text-neutral-500 ${p.onSyncNow ? '-mt-3' : ''}`}>
                    Prochaine synchro automatique : {p.nextRunLabel.toLowerCase()}
                </p>

                {p.sources.some((s) => s.health === 'FAILING') && (
                    <p className="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-700">
                        Synchro à surveiller :{' '}
                        {p.sources
                            .filter((s) => s.health === 'FAILING')
                            .map((s) => s.name)
                            .join(', ')}{' '}
                        ne nourrit plus le catalogue.
                    </p>
                )}
                <StatRow className="grid-cols-3">
                    <Stat value={p.stats.races.toLocaleString('fr-FR')} label="courses" />
                    <Stat value={p.stats.upcoming.toLocaleString('fr-FR')} label="à venir" />
                    <Stat value={`${Math.round((p.stats.withTrack / Math.max(1, p.stats.races)) * 100)} %`} label="avec tracé" />
                </StatRow>

                <section>
                    <h2 className="mb-2 flex items-center gap-1.5 text-sm font-bold text-neutral-800">
                        <MapPinned size={15} className="text-brand-600" /> Régions synchronisées la nuit
                    </h2>
                    <div className="flex flex-wrap gap-2">
                        {p.zones.map((z) => (
                            <span
                                key={z}
                                className="inline-flex h-9 items-center gap-1 rounded-lg border border-neutral-200 bg-white pl-3 pr-1.5 text-sm font-semibold text-neutral-800"
                            >
                                {z}
                                {p.onRemoveZone && (
                                    <button onClick={() => p.onRemoveZone?.(z)} className="p-1 text-neutral-400" aria-label={`Retirer ${z}`}>
                                        <X size={15} />
                                    </button>
                                )}
                            </span>
                        ))}
                        {p.onAddZone && (
                            <button
                                onClick={p.onAddZone}
                                className="inline-flex h-9 items-center gap-1 rounded-lg border border-dashed border-neutral-300 px-3 text-sm font-semibold text-neutral-500"
                            >
                                <Plus size={15} /> Région
                            </button>
                        )}
                    </div>
                    <p className="mt-2 text-xs text-neutral-500">Ailleurs, la recherche marche aussi : synchro à la demande ou ajout par lien.</p>
                </section>

                <section>
                    <h2 className="mb-2 text-sm font-bold text-neutral-800">Sources</h2>
                    <ul className="space-y-2">
                        {p.sources.map((s) => (
                            <li key={s.key} className={`rounded-2xl border border-neutral-200 bg-white p-3 ${s.enabled ? '' : 'opacity-55'}`}>
                                <div className="flex items-start gap-3">
                                    <div className="min-w-0 flex-1">
                                        <p className="text-[15px] font-semibold text-neutral-900">{s.name}</p>
                                        <p className="text-xs text-neutral-500">{s.description}</p>
                                    </div>
                                    {p.onToggleSource && (
                                        <Toggle
                                            on={s.enabled}
                                            label={s.enabled ? 'Désactiver' : 'Activer'}
                                            onChange={() => p.onToggleSource?.(s.key, !s.enabled)}
                                        />
                                    )}
                                </div>
                                <div className="mt-2.5 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs text-neutral-500">
                                    <StateBadge state={s.state} />
                                    <span>{s.lastRunAt ? formatAgo(s.lastRunAt, now) : 'jamais'}</span>
                                    {s.added > 0 && <span className="font-semibold text-emerald-700">+{s.added}</span>}
                                    {s.updated > 0 && <span>{s.updated} mises à jour</span>}
                                    {s.errors > 0 && <span className="font-semibold text-rose-600">{s.errors} erreurs</span>}
                                    <span className="ml-auto font-semibold text-neutral-700">{s.racesTotal.toLocaleString('fr-FR')} courses</span>
                                </div>
                                {s.health && s.health !== 'OK' && (s.problems ?? []).length > 0 && (
                                    <ul
                                        className={`mt-2 space-y-0.5 rounded-lg px-2.5 py-1.5 text-xs ${s.health === 'FAILING' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-800'}`}
                                    >
                                        {(s.problems ?? []).map((problem) => (
                                            <li key={problem}>{problem}</li>
                                        ))}
                                    </ul>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>

                <ToAddByHand races={p.toAddByHand ?? []} />

                <section>
                    <h2 className="mb-2 text-sm font-bold text-neutral-800">Derniers passages</h2>
                    <ul className="divide-y divide-neutral-100 rounded-2xl border border-neutral-200 bg-white">
                        {p.runs.map((r) => (
                            <li key={r.id} className="flex items-center gap-3 px-3 py-2.5">
                                <div className="min-w-0 flex-1">
                                    <p className="text-sm font-semibold text-neutral-900">
                                        {new Date(r.startedAt).toLocaleString('fr-FR', {
                                            weekday: 'short',
                                            day: 'numeric',
                                            month: 'short',
                                            hour: '2-digit',
                                            minute: '2-digit',
                                        })}
                                    </p>
                                    <p className="text-xs text-neutral-500">
                                        {r.trigger === 'NIGHTLY' ? 'Nuit' : 'Manuel'}
                                        {r.source && ` · ${r.source}`} ·{' '}
                                        {r.durationSeconds < 60 ? `${r.durationSeconds} s` : `${Math.round(r.durationSeconds / 60)} min`} ·{' '}
                                        <span className="text-emerald-700">+{r.added}</span> · {r.updated} maj
                                        {r.merged > 0 && ` · ${r.merged} fusionnées`}
                                        {r.errors > 0 && <span className="text-rose-600"> · {r.errors} err.</span>}
                                    </p>
                                </div>
                                <StateBadge state={r.state} />
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </div>
    );
}
