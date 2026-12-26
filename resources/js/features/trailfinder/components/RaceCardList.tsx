import { useEffect, useState } from 'react';
import type { UIEvent } from 'react';
import type { RaceSummary } from '../domain/types';
import { RaceCard } from './RaceCard';

const PAGE = 10;

/** The list owns its scroll: 10 cards, then 10 more when it reaches its bottom. */
export function RaceCardList({ races, onOpen }: { races: RaceSummary[]; onOpen?: (editionId: string) => void }) {
    const [shown, setShown] = useState(PAGE);
    useEffect(() => setShown(PAGE), [races]);

    function onScroll(e: UIEvent<HTMLDivElement>) {
        const el = e.currentTarget;
        if (el.scrollTop + el.clientHeight >= el.scrollHeight - 80 && shown < races.length) setShown((n) => n + PAGE);
    }

    if (races.length === 0) {
        return (
            <div className="flex h-full flex-col items-center justify-center gap-1 px-8 text-center">
                <p className="text-[15px] font-semibold text-neutral-800">Aucune course ici</p>
                <p className="text-sm text-neutral-500">Élargis le rayon, retire un filtre, ou ajoute une course avec son lien (+).</p>
            </div>
        );
    }

    return (
        <div onScroll={onScroll} className="h-full overflow-y-auto px-4 pb-4">
            <p className="pb-2 text-xs font-medium text-neutral-400">
                {races.length} course{races.length > 1 ? 's' : ''} · par date
            </p>
            <ul className="space-y-2">
                {races.slice(0, shown).map((r) => (
                    <li key={r.editionId}>
                        <RaceCard race={r} onOpen={onOpen} />
                    </li>
                ))}
            </ul>
        </div>
    );
}
