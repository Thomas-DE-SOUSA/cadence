import { ChevronRight, Link2, List, Map as MapIcon, RefreshCw, Search, X } from 'lucide-react';
import { type RaceAlert, RaceAlerts } from '../components/RaceAlerts';
import { RaceCard } from '../components/RaceCard';
import { RaceCardList } from '../components/RaceCardList';
import { RaceFilterBar, type FilterChip } from '../components/RaceFilterBar';
import { RacesMap } from '../components/RacesMap';
import type { RaceSearchCriteria, RaceSummary } from '../domain/types';

export interface RaceSearchViewProps {
    criteria: RaceSearchCriteria;
    origin: { lat: number; lon: number };
    races: RaceSummary[];
    chips: FilterChip[];
    mode: 'list' | 'map';
    /** Race touched on the map, shown as a card above the tab bar. */
    selectedId: string | null;
    onQueryChange?: (query: string) => void;
    onOpenFilters?: () => void;
    onRemoveChip?: (key: string) => void;
    onMode?: (mode: 'list' | 'map') => void;
    onSelect?: (editionId: string | null) => void;
    onOpen?: (editionId: string) => void;
    onAddByUrl?: () => void;
    onOpenSources?: () => void;
    /** Unseen alerts of followed races. */
    alerts?: RaceAlert[];
    onOpenAlert?: (a: RaceAlert) => void;
    onDismissAlert?: (a: RaceAlert) => void;
    /** Admins: sources that stopped feeding the catalogue. */
    syncTroubles?: { name: string; level: 'WARNING' | 'FAILING'; problem: string }[];
}

const ICON_BTN = 'flex h-10 w-10 items-center justify-center rounded-full border border-neutral-200 bg-white text-neutral-700 active:bg-neutral-50';

/** "Courses" on the phone: title, search + list/map, filter chips, then the cards or the map. */
export function RaceSearchView(p: RaceSearchViewProps) {
    const selected = p.races.find((r) => r.editionId === p.selectedId) ?? null;
    return (
        <div className="flex h-full flex-col">
            <div className="shrink-0 space-y-2.5 px-4 pt-4">
                <div className="flex items-center gap-2">
                    <h1 className="flex-1 text-[26px] font-extrabold tracking-tight">Courses</h1>
                    <button onClick={p.onOpenSources} className={ICON_BTN} aria-label="Sources et synchro">
                        <RefreshCw size={17} />
                    </button>
                    {p.onAddByUrl && (
                        <button
                            onClick={p.onAddByUrl}
                            className="flex h-10 w-10 items-center justify-center rounded-full bg-brand-500 text-white shadow-md shadow-brand-500/25"
                            aria-label="Ajouter une course par son lien"
                        >
                            <Link2 size={19} />
                        </button>
                    )}
                </div>
                <div className="flex items-center gap-2">
                    <label className="relative flex-1">
                        <Search size={17} className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400" />
                        <input
                            value={p.criteria.query}
                            onChange={(e) => p.onQueryChange?.(e.target.value)}
                            placeholder="Nom, ville…"
                            className="h-11 w-full rounded-xl border border-neutral-200 bg-white pl-10 pr-9 text-base outline-none focus:border-brand-500/60"
                        />
                        {p.criteria.query && (
                            <button
                                onClick={() => p.onQueryChange?.('')}
                                className="absolute right-2 top-1/2 -translate-y-1/2 p-1 text-neutral-400"
                                aria-label="Effacer"
                            >
                                <X size={16} />
                            </button>
                        )}
                    </label>
                    <div className="flex h-11 shrink-0 rounded-xl border border-neutral-200 bg-white p-1">
                        {(['list', 'map'] as const).map((m) => (
                            <button
                                key={m}
                                onClick={() => p.onMode?.(m)}
                                aria-pressed={p.mode === m}
                                aria-label={m === 'list' ? 'Liste' : 'Carte'}
                                className={`flex w-10 items-center justify-center rounded-lg ${p.mode === m ? 'bg-brand-500 text-white' : 'text-neutral-500'}`}
                            >
                                {m === 'list' ? <List size={18} /> : <MapIcon size={18} />}
                            </button>
                        ))}
                    </div>
                </div>
                {(p.syncTroubles ?? []).length > 0 && (
                    <button
                        onClick={p.onOpenSources}
                        className={`w-full cursor-pointer rounded-xl border px-3 py-1.5 text-left text-xs ${
                            (p.syncTroubles ?? []).some((t) => t.level === 'FAILING')
                                ? 'border-rose-200 bg-rose-50 text-rose-700'
                                : 'border-amber-200 bg-amber-50 text-amber-800'
                        }`}
                    >
                        <b>Synchro :</b> {(p.syncTroubles ?? []).map((t) => `${t.name} — ${t.problem}`).join(' · ')}
                    </button>
                )}
                <RaceAlerts alerts={p.alerts ?? []} onOpen={p.onOpenAlert} onDismiss={p.onDismissAlert} />
                <RaceFilterBar
                    originLabel={p.criteria.originLabel}
                    radiusKm={p.criteria.radiusKm}
                    chips={p.chips}
                    onOpenFilters={p.onOpenFilters}
                    onRemove={p.onRemoveChip}
                />
            </div>

            <div className="relative min-h-0 flex-1 pt-1">
                {p.mode === 'list' ? (
                    <RaceCardList races={p.races} onOpen={p.onOpen} />
                ) : (
                    <>
                        <RacesMap
                            races={p.races}
                            origin={{ ...p.origin, label: p.criteria.originLabel }}
                            radiusKm={p.criteria.radiusKm}
                            selectedId={p.selectedId}
                            onSelect={p.onSelect}
                            className="absolute inset-0"
                        />
                        {selected && (
                            <div className="absolute inset-x-3 bottom-3 z-10 space-y-2">
                                <RaceCard race={selected} onOpen={p.onOpen} selected />
                                <button
                                    onClick={() => p.onOpen?.(selected.editionId)}
                                    className="flex h-11 w-full items-center justify-center gap-1 rounded-xl bg-neutral-900 text-[15px] font-semibold text-white"
                                >
                                    Voir la course <ChevronRight size={17} />
                                </button>
                            </div>
                        )}
                    </>
                )}
            </div>
        </div>
    );
}
