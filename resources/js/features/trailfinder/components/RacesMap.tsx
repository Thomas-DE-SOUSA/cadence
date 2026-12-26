import { useEffect, useRef } from 'react';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { addBaseLayer } from './tiles';
import type { RaceSummary } from '../domain/types';

interface Props {
    races: RaceSummary[];
    origin: { lat: number; lon: number; label: string };
    radiusKm: number;
    selectedId: string | null;
    onSelect?: (editionId: string) => void;
    className?: string;
}

/**
 * Map of the search: the origin address, the search radius and one marker per
 * race (green = upcoming, grey = past, filled = selected / hovered row).
 */
export function RacesMap({ races, origin, radiusKm, selectedId, onSelect, className = '' }: Props) {
    const ref = useRef<HTMLDivElement>(null);
    const markers = useRef(new Map<string, L.CircleMarker>());
    const onSelectRef = useRef(onSelect);
    onSelectRef.current = onSelect;

    // Build the map once per search (origin, radius, results)…
    useEffect(() => {
        if (!ref.current) return;
        const map = L.map(ref.current, { zoomControl: false });
        addBaseLayer(map);

        L.circle([origin.lat, origin.lon], {
            radius: radiusKm * 1000,
            color: '#1c855a',
            weight: 1.5,
            dashArray: '5 5',
            fillColor: '#1c855a',
            fillOpacity: 0.05,
        }).addTo(map);
        L.circleMarker([origin.lat, origin.lon], {
            radius: 5,
            color: '#fff',
            weight: 2,
            fillColor: '#18181b',
            fillOpacity: 1,
        })
            .bindTooltip(origin.label)
            .addTo(map);

        markers.current.clear();
        for (const r of races) {
            const m = L.circleMarker([r.lat, r.lon], style(r.isPast, false))
                .bindTooltip(`${r.name} · ${r.city}`)
                .on('click', () => onSelectRef.current?.(r.editionId))
                .addTo(map);
            markers.current.set(r.editionId, m);
        }

        // Bounds from the origin, not from the circle: a circle needs a map view to measure itself.
        map.fitBounds(L.latLng(origin.lat, origin.lon).toBounds(radiusKm * 2000), { padding: [12, 12] });
        L.control.zoom({ position: 'topright' }).addTo(map);
        setTimeout(() => map.invalidateSize(), 60);
        return () => {
            map.remove();
        };
    }, [races, origin.lat, origin.lon, origin.label, radiusKm]);

    // …and only restyle markers when the hovered / selected row changes.
    useEffect(() => {
        for (const r of races) {
            const m = markers.current.get(r.editionId);
            if (!m) continue;
            const selected = r.editionId === selectedId;
            m.setStyle(style(r.isPast, selected));
            m.setRadius(selected ? 10 : 7);
            if (selected) m.bringToFront();
        }
    }, [selectedId, races]);

    return <div ref={ref} className={`z-0 ${className}`} />;
}

function style(isPast: boolean, selected: boolean): L.CircleMarkerOptions {
    return {
        radius: selected ? 10 : 7,
        color: selected ? '#18181b' : '#fff',
        weight: 2,
        fillColor: isPast ? '#a1a1aa' : '#1c855a',
        fillOpacity: selected ? 1 : 0.85,
    };
}
