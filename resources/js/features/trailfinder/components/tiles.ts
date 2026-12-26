import L from 'leaflet';

/**
 * Base map for Trailfinder maps. OpenStreetMap's standard tiles: Carto's
 * (used by the activity map) answer "API key required" outside allowed origins.
 */
export function addBaseLayer(map: L.Map): void {
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '© OpenStreetMap',
    }).addTo(map);
}
