// 1. Mapové podklady
const klasickaMapa = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
});

const leteckaMapa = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
    maxNativeZoom: 18,
    maxZoom: 19,
    attribution: '&copy; Esri, Maxar, Earthstar Geographics'
});

// 2. Inicializace mapy (výchozí zoom 13 zobrazí přehled katastrálních území)
const map = L.map('map', {
    preferCanvas: true,
    layers: [klasickaMapa]
}).setView([50.4372, 15.3518], 13);

L.control.layers({
    'Klasická mapa': klasickaMapa,
    'Letecká mapa': leteckaMapa
}).addTo(map);

L.control.scale({
    imperial: false
}).addTo(map);

const DETAIL_ZOOM = 16;
let activeKuNazev = null;
let activeKuGeojson = null; // V paměti drží vždy jen jedno aktuálně otevřené KÚ
let wasHighZoom = false;

// 3. Vrstva detailních parcel (interactive: false vypne přepočty při pohybu myší)
const parcelsLayer = L.geoJSON(null, {
    interactive: false,
    style: {
        color: '#2790CF',
        weight: 1.5,
        fillColor: '#2790CF',
        fillOpacity: 0.15
    }
}).addTo(map);

// 4. Vrstva katastrálních území (podle ku_nazev)
const kuLayer = L.geoJSON(null, {
    style: styleKuFeature,
    onEachFeature: (feature, layer) => {
        const nazev = feature.properties.ku_nazev;
        const pocet = feature.properties.pocet_parcel;
        layer.bindTooltip(`${nazev} (${pocet} parcel)`, { sticky: true });

        layer.on('click', () => {
            if (map.getZoom() > DETAIL_ZOOM || activeKuNazev === nazev) {
                return;
            }
            selectKu(nazev);
        });
    }
}).addTo(map);

function styleKuFeature(feature) {
    const isHighZoom = map.getZoom() > DETAIL_ZOOM;
    const isSelected = feature.properties.ku_nazev === activeKuNazev;

    if (isHighZoom || isSelected) {
        return {
            color: '#0f172a',
            weight: 2.5,
            dashArray: '6, 4',
            fill: false
        };
    }

    return {
        color: '#2790CF',
        weight: 2,
        fill: true,
        fillColor: '#2790CF',
        fillOpacity: 0.18
    };
}

// Načtení přehledových polygonů katastrálních území při startu
async function initKatastralniUzemi() {
    const response = await fetch('api.php?type=ku');
    const geojson = await response.json();
    kuLayer.addData(geojson);
}

// Rozkliknutí konkrétního KÚ – smaže předchozí z obrazovky i z paměti a načte nové
async function selectKu(nazev) {
    activeKuNazev = nazev;
    activeKuGeojson = null;
    kuLayer.setStyle(styleKuFeature);

    kuLayer.eachLayer((layer) => {
        if (layer.feature.properties.ku_nazev === nazev) {
            layer.unbindTooltip();
        } else if (!layer.getTooltip()) {
            const props = layer.feature.properties;
            layer.bindTooltip(`${props.ku_nazev} (${props.pocet_parcel} parcel)`, { sticky: true });
        }
    });

    const response = await fetch('api.php?ku_nazev=' + encodeURIComponent(nazev));
    activeKuGeojson = await response.json();

    parcelsLayer.clearLayers();
    parcelsLayer.addData(activeKuGeojson);
}

// Reakce na posun nebo změnu přiblížení mapy
async function handleMapMove() {
    const isHighZoom = map.getZoom() > DETAIL_ZOOM;

    // Režim KÚ (zoom <= 16): při posunu nebo přibližování nic nestahujeme ani nemažeme
    if (!isHighZoom) {
        if (wasHighZoom) {
            wasHighZoom = false;
            kuLayer.setStyle(styleKuFeature);

            if (activeKuGeojson !== null) {
                parcelsLayer.clearLayers();
                parcelsLayer.addData(activeKuGeojson);
            } else {
                parcelsLayer.clearLayers();
            }
        }
        return;
    }

    // Vysoký zoom (> 16): rozsvítí všechny parcely v aktuálním výřezu i přes hranici KÚ
    if (!wasHighZoom) {
        wasHighZoom = true;
        kuLayer.setStyle(styleKuFeature);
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

initKatastralniUzemi();
map.on('moveend', handleMapMove);