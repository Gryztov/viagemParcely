// 1. Inicializace mapy na střed Jičína se zapnutým rychlým Canvas vykreslováním
const map = L.map('map', {
    preferCanvas: true
}).setView([50.4372, 15.3518], 16);

// 2. Podkladová mapa z OpenStreetMap
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
}).addTo(map);

// 3. Vrstva pro vykreslení hranic parcel
const parcelsLayer = L.geoJSON(null, {
    style: {
        color: '#2563eb',
        weight: 1.5,
        fillColor: '#3b82f6',
        fillOpacity: 0.15
    }
}).addTo(map);

// 4. Načtení parcel z api.php podle aktuálního výřezu obrazovky
async function loadParcels() {
    // Při velkém oddálení parcely nekreslíme, aby se mapa nesekala
    if (map.getZoom() < 14) {
        parcelsLayer.clearLayers();
        return;
    }

    const bounds = map.getBounds();
    const params = new URLSearchParams({
        minLat: bounds.getSouth(),
        maxLat: bounds.getNorth(),
        minLng: bounds.getWest(),
        maxLng: bounds.getEast()
    });

    const response = await fetch('api.php?' + params.toString());
    const geojson = await response.json();

    parcelsLayer.clearLayers();
    parcelsLayer.addData(geojson);
}

// Načíst hned při otevření a pak po každém posunu nebo přiblížení mapy
loadParcels();
map.on('moveend', loadParcels);