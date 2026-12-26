import { ChevronRight, Flag } from 'lucide-react';
import { formatDuration } from '@/features/activity/domain/format';
import type { EditionSummary } from '../domain/types';

/**
 * "Tu l'as courue en 2026 · 28 km en 2:41:12" — only when I ran an earlier
 * edition (no list of years: the editions themselves are of no interest).
 */
export function PastRunsNote({
    editions,
    currentEditionId,
    onOpen,
}: {
    editions: EditionSummary[];
    currentEditionId: string;
    onOpen?: (editionId: string) => void;
}) {
    const runs = editions.filter((e) => e.participation && e.editionId !== currentEditionId);
    if (runs.length === 0) return null;
    return (
        <div className="space-y-1.5">
            {runs.map((e) => (
                <button
                    key={e.editionId}
                    onClick={() => onOpen?.(e.editionId)}
                    className="flex w-full items-center gap-2.5 rounded-xl bg-amber-50 px-3 py-2.5 text-left text-sm text-amber-800"
                >
                    <Flag size={16} className="shrink-0 text-amber-600" />
                    <span className="flex-1">
                        Tu l'as courue en <b>{e.year}</b> · {e.participation!.eventName} en <b>{formatDuration(e.participation!.movingSeconds)}</b>
                    </span>
                    <ChevronRight size={16} className="text-amber-400" />
                </button>
            ))}
        </div>
    );
}
