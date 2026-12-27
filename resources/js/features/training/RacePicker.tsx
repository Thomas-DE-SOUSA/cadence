import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { type PickableRace, RacePickerSheet } from './RacePickerSheet';

/** Container: searches the race catalogue and points the program at the chosen race and event. */
export function RacePicker({ programId, open, onClose }: { programId: string; open: boolean; onClose: () => void }) {
    const [query, setQuery] = useState('');
    const [races, setRaces] = useState<PickableRace[]>([]);
    const [searching, setSearching] = useState(false);
    const [selected, setSelected] = useState<string | null>(null);
    const [eventMeters, setEventMeters] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        const q = query.trim();
        if (q.length < 2) {
            setRaces([]);
            return;
        }
        setSearching(true);
        const controller = new AbortController();
        const timer = setTimeout(() => {
            fetch(`/races/find?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, signal: controller.signal })
                .then((r) => (r.ok ? r.json() : { races: [] }))
                .then((data: { races: PickableRace[] }) => setRaces(data.races))
                .catch(() => undefined)
                .finally(() => setSearching(false));
        }, 250);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query]);

    const select = (key: string) => {
        setSelected(key);
        const race = races.find((r) => `${r.raceId}|${r.date}` === key);
        setEventMeters(race && race.events.length === 1 ? race.events[0].distanceMeters : null);
    };

    const submit = () => {
        const race = races.find((r) => `${r.raceId}|${r.date}` === selected);
        if (!race || eventMeters === null) return;
        setSaving(true);
        router.patch(
            `/program/${programId}/race`,
            { race_name: race.name, race_date: race.date, event_meters: eventMeters },
            {
                preserveScroll: true,
                onSuccess: onClose,
                onError: (errors) => toast.error(errors.race ?? "La course n'a pas pu être rattachée."),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <RacePickerSheet
            open={open}
            query={query}
            races={races}
            searching={searching}
            selected={selected}
            eventMeters={eventMeters}
            saving={saving}
            onQueryChange={setQuery}
            onSelect={select}
            onEvent={setEventMeters}
            onClose={onClose}
            onSubmit={submit}
        />
    );
}
