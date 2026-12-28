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
export interface MapPin {
    lat: number;
    lon: number;
    /** Short text in the pin ("5", "⚡"). */
    text: string;
    title: string;
    tone: 'km' | 'marker';
}

export function TrackMap({
    lines,
    pins = [],
    className = '',
    zoomControl = true,
}: {
    lines: TrackLine[];
    /** Small labelled pins along the track: kilometre posts, aid stations… */
    pins?: MapPin[];
    className?: string;
    zoomControl?: boolean;
}) {
    const ref = useRef<HTMLDivElement>(null);
    const linesRef = useRef(lines);
    linesRef.current = lines;
    const pinsRef = useRef(pins);
    pinsRef.current = pins;
    // Rebuild only when the drawn tracks really change, not on every parent render.
    const signature =
        lines.map((l) => `${l.color}:${l.points.length}:${l.points[0]?.lat ?? ''}`).join('|') + pins.map((p) => `${p.text}@${p.lat.toFixed(5)}`).join(',');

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
        for (const p of pinsRef.current) {
            const style =
                p.tone === 'km'
                    ? 'background:#fff;color:#156b48;border:1.5px solid #156b48;font-size:10px;'
                    : 'background:#f59e0b;color:#fff;border:1.5px solid #fff;font-size:11px;';
            // Elements, not HTML strings: pin titles can be typed by the user.
            const badge = document.createElement('span');
            badge.style.cssText = `${style}display:flex;width:22px;height:22px;align-items:center;justify-content:center;border-radius:9999px;font-weight:700;box-shadow:0 1px 3px rgba(0,0,0,.25)`;
            badge.textContent = p.text;
            const tip = document.createElement('span');
            tip.textContent = p.title;
            L.marker([p.lat, p.lon], { icon: L.divIcon({ className: '', iconSize: [22, 22], iconAnchor: [11, 11], html: badge }) })
                .bindTooltip(tip)
                .addTo(map);
        }
        map.fitBounds(bounds, { padding: [24, 24] });
        if (zoomControl) L.control.zoom({ position: 'topright' }).addTo(map);
        setTimeout(() => map.invalidateSize(), 60);
        return () => {
            map.remove();
        };
    }, [signature, zoomControl]);

    return <div ref={ref} className={`z-0 ${className}`} />;
}
