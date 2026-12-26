import { useEffect, useRef } from 'react';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { addBaseLayer } from './tiles';

/** Street map centred on the race town, with a marker — while no track is known. */
export function PlaceMap({ lat, lon, className = '' }: { lat: number; lon: number; className?: string }) {
    const ref = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!ref.current) return;
        const map = L.map(ref.current, { zoomControl: false, scrollWheelZoom: false }).setView([lat, lon], 12);
        addBaseLayer(map);
        L.circleMarker([lat, lon], { radius: 9, color: '#ffffff', weight: 3, fillColor: '#1c855a', fillOpacity: 1 }).addTo(map);
        return () => {
            map.remove();
        };
    }, [lat, lon]);

    return <div ref={ref} className={`z-0 ${className}`} />;
}
