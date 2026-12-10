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

// 2. Inicializace mapy na střed Jičína
const map = L.map('map', {
    preferCanvas: true,
    layers: [klasickaMapa]
}).setView([50.4372, 15.3518], 16);

// 3. Přepínač mapových podkladů a měřítko
L.control.layers({
    'Klasická mapa': klasickaMapa,
    'Letecká mapa': leteckaMapa
}).addTo(map);

L.control.scale({
    imperial: false
}).addTo(map);

// 4. Paměť už vykreslených parcel a stažených oblastí
const loadedParcels = new Map(); // ruian_id -> Leaflet vrstva parcely
const fetchedRects = [];         // oblasti, které už máme kompletně stažené
let fetchTimer = null;
let currentController = null;

// 5. Vrstva pro vykreslení hranic parcel
const parcelsLayer = L.geoJSON(null, {
    style: {
        color: '#2790CF',
        weight: 1.5,
        fillColor: '#2790CF',
        fillOpacity: 0.15
    },
    onEachFeature: (feature, layer) => {
        loadedParcels.set(feature.properties.ruian_id, layer);
    }
}).addTo(map);


// Smaže parcely, které jsou mimo obrazovku a její 30% okolí
function pruneFarParcels() {
    const keepBounds = map.getBounds().pad(0.3);

    for (const [id, layer] of loadedParcels.entries()) {
        if (!keepBounds.intersects(layer.getBounds())) {
            parcelsLayer.removeLayer(layer);
            loadedParcels.delete(id);
        }
    }

    for (let i = fetchedRects.length - 1; i >= 0; i--) {
        if (!keepBounds.contains(fetchedRects[i])) {
            fetchedRects.splice(i, 1);
        }
    }
}

// 6. Chytré načítání parcel
async function loadParcels() {
    if (map.getZoom() < 15) {
        parcelsLayer.clearLayers();
        loadedParcels.clear();
        fetchedRects.length = 0;
        return;
    }

    const bounds = map.getBounds();

    // Promažeme parcely, které zůstaly absurdně daleko
    pruneFarParcels();

    // Pokud je aktuální výřez celý uvnitř už stažené oblasti (např. při přiblížení),
    // serveru se vůbec neptáme
    if (fetchedRects.some(rect => rect.contains(bounds))) {
        return;
    }

    // Zrušíme nedokončený předchozí dotaz, pokud uživatel hýbe mapou rychle
    if (currentController) {
        currentController.abort();
    }
    currentController = new AbortController();

    const params = new URLSearchParams({
        minLat: bounds.getSouth(),
        maxLat: bounds.getNorth(),
        minLng: bounds.getWest(),
        maxLng: bounds.getEast()
    });

    try {
        const response = await fetch('api.php?' + params.toString(), {
            signal: currentController.signal
        });
        const geojson = await response.json();

        // Do mapy přidáme JEN ty parcely, které tam ještě nejsou
        const newFeatures = geojson.features.filter(
            f => !loadedParcels.has(f.properties.ruian_id)
        );

        if (newFeatures.length > 0) {
            parcelsLayer.addData({
                type: 'FeatureCollection',
                features: newFeatures
            });
        }

        // Oblast uložíme jako kompletně staženou jen tehdy, když nenarazila na limit 15 000 parcel
        if (geojson.count < 15000) {
            fetchedRects.push(bounds);
            if (fetchedRects.length > 15) {
                fetchedRects.shift();
            }
        }
    } catch (err) {
        if (err.name !== 'AbortError') {
            console.error('Chyba při načítání parcel:', err);
        }
    }
}

// Krátké zpoždění (150 ms) zabrání zbytečným dotazům při rychlém klikání na + / -
function scheduleLoadParcels() {
    clearTimeout(fetchTimer);
    fetchTimer = setTimeout(loadParcels, 150);
}

loadParcels();
map.on('moveend', scheduleLoadParcels);