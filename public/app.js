// 1. Definice mapových podkladů (klasická + letecká)
const klasickaMapa = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
});

const leteckaMapa = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
    maxNativeZoom: 18,
    maxZoom: 19,
    attribution: '&copy; Esri, Maxar, Earthstar Geographics'
});

// 2. Inicializace mapy na střed Jičína (výchozí je klasická mapa)
const map = L.map('map', {
    preferCanvas: true,
    layers: [klasickaMapa]
}).setView([50.4372, 15.3518], 16);

// 3. Přepínač mapových podkladů vpravo nahoře
L.control.layers({
    'Klasická mapa': klasickaMapa,
    'Letecká mapa': leteckaMapa
}).addTo(map);

// 4. Grafické měřítko vlevo dole (pouze metry a kilometry)
L.control.scale({
    imperial: false
}).addTo(map);

// 5. Vrstva pro vykreslení hranic parcel
const parcelsLayer = L.geoJSON(null, {
    style: {
        color: '#2790CF',
        weight: 1.5,
        fillColor: '#2790CF',
        fillOpacity: 0.15
    }
}).addTo(map);
// 6. Načtení parcel z api.php podle aktuálního výřezu obrazovky
async function loadParcels() {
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

loadParcels();
map.on('moveend', loadParcels);