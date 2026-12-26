import { useEffect, useRef } from 'react';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { addBaseLayer } from './tiles';
import type { TrackPoint } from '../domain/types';

export interface TrackLine {
    points: TrackPoint[];
    color: string;
    dashed?: boolean;
}

/**
 * Street map with one or more tracks: the official race track (brand green) and,
 * once the athlete ran it, their own GPX on top (orange, dashed).
 */
export function TrackMap({ lines, className = '', zoomControl = true }: { lines: TrackLine[]; className?: string; zoomControl?: boolean }) {
    const ref = useRef<HTMLDivElement>(null);
    const linesRef = useRef(lines);
    linesRef.current = lines;
    // Rebuild only when the drawn tracks really change, not on every parent render.
    const signature = lines.map((l) => `${l.color}:${l.points.length}:${l.points[0]?.lat ?? ''}`).join('|');

    useEffect(() => {
        const lines = linesRef.current;
        const drawable = lines.filter((l) => l.points.length > 1);
        if (!ref.current || drawable.length === 0) return;
        const map = L.map(ref.current, {
            zoomControl: false,
            scrollWheelZoom: false,
        });
        addBaseLayer(map);

        const bounds = L.latLngBounds([]);
        for (const l of drawable) {
            const latlngs = l.points.map((p) => [p.lat, p.lon] as [number, number]);
            const poly = L.polyline(latlngs, {
                color: l.color,
                weight: l.dashed ? 3 : 4,
                opacity: 0.95,
                dashArray: l.dashed ? '6 6' : undefined,
            }).addTo(map);
            bounds.extend(poly.getBounds());
        }
        const first = drawable[0].points;
        L.circleMarker([first[0].lat, first[0].lon], {
            radius: 6,
            color: '#fff',
            weight: 2,
            fillColor: '#10b981',
            fillOpacity: 1,
        })
            .bindTooltip('Départ')
            .addTo(map);
        const last = first[first.length - 1];
        L.circleMarker([last.lat, last.lon], {
            radius: 6,
            color: '#fff',
            weight: 2,
            fillColor: '#156b48',
            fillOpacity: 1,
        })
            .bindTooltip('Arrivée')
            .addTo(map);
        map.fitBounds(bounds, { padding: [24, 24] });
        if (zoomControl) L.control.zoom({ position: 'topright' }).addTo(map);
        setTimeout(() => map.invalidateSize(), 60);
        return () => {
            map.remove();
        };
    }, [signature, zoomControl]);

    return <div ref={ref} className={`z-0 ${className}`} />;
}
