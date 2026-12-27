import { Head, router } from '@inertiajs/react';
import { useEffect, type ReactNode } from 'react';
import { AppLayout } from '@/layouts/AppLayout';
import type { SourceStatus, SyncRunRow } from '@/features/trailfinder/domain/types';
import { RaceSourcesView } from '@/features/trailfinder/views/RaceSourcesView';
import type { DiscoveredRace } from '@/features/trailfinder/components/ToAddByHand';

interface Props {
    now: string;
    sources: SourceStatus[];
    runs: SyncRunRow[];
    zones: string[];
    stats: { races: number; upcoming: number; withTrack: number };
    nextRunLabel: string;
    syncing: boolean;
    canSync: boolean;
    toAddByHand: DiscoveredRace[];
}

/** Container of "Sources & synchro": refreshes itself while a sync runs. */
export default function RaceSources(p: Props) {
    useEffect(() => {
        if (!p.syncing) return;
        const timer = window.setInterval(() => router.reload({ only: ['now', 'sources', 'runs', 'stats', 'syncing'] }), 5000);
        return () => window.clearInterval(timer);
    }, [p.syncing]);

    return (
        <>
            <Head title="Sources & synchro" />
            <RaceSourcesView
                now={p.now}
                sources={p.sources}
                runs={p.runs}
                zones={p.zones}
                stats={p.stats}
                nextRunLabel={p.nextRunLabel}
                toAddByHand={p.toAddByHand}
                syncing={p.syncing}
                onBack={() => router.visit('/races')}
                onSyncNow={p.canSync ? () => router.post('/races/sync', {}, { preserveScroll: true }) : undefined}
            />
        </>
    );
}

RaceSources.layout = (page: ReactNode) => <AppLayout fullBleed>{page}</AppLayout>;
