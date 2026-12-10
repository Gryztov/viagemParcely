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

// 2. Inicializace mapy
const map = L.map('map', {
    preferCanvas: true,
    layers: [klasickaMapa]
}).setView([50.4372, 15.3518], 13);

// 3. Přepínač mapových podkladů a měřítko
L.control.layers({
    'Klasická mapa': klasickaMapa,
    'Letecká mapa': leteckaMapa
}).addTo(map);

L.control.scale({
    imperial: false
}).addTo(map);

const PARCEL_MIN_ZOOM = 16;

// Styly pro běžnou a vybranou parcelu
const PARCEL_DEFAULT_STYLE = {
    color: '#2790CF',
    weight: 1.5,
    opacity: 1,
    fillColor: '#2790CF',
    fillOpacity: 0.15
};

const PARCEL_SELECTED_STYLE = {
    color: '#0f172a',
    weight: 3,
    opacity: 1,
    fillColor: '#0f172a',
    fillOpacity: 0.45
};

// 4. Paměť vykreslených parcel, stažených oblastí a aktuálně vybrané parcely
const loadedParcels = new Map(); // ruian_id -> Leaflet vrstva parcely
const fetchedRects = [];         // oblasti, které už máme kompletně stažené
let fetchTimer = null;
let currentController = null;

let selectedParcel = null;       // data (properties) aktuálně vybrané parcely
let selectedParcelLayer = null;  // aktuálně zvýrazněná vrstva parcely v mapě

// Prvky pravého vysouvacího panelu
const parcelPanel = document.getElementById('parcel-panel');
const closePanelBtn = document.getElementById('close-panel-btn');
const detailParcelniCislo = document.getElementById('detail-parcelni-cislo');
const detailKuNazev = document.getElementById('detail-ku-nazev');
const detailKuKod = document.getElementById('detail-ku-kod');
const detailVymera = document.getElementById('detail-vymera');
const detailDruhPozemku = document.getElementById('detail-druh-pozemku');
const detailRuianId = document.getElementById('detail-ruian-id');

// Zabrání prokliknutí z panelu do mapy pod ním
L.DomEvent.disableClickPropagation(parcelPanel);
L.DomEvent.disableScrollPropagation(parcelPanel);

function openParcelPanel(props) {
    detailParcelniCislo.textContent = props.parcelni_cislo || 'Neuvedeno';
    detailKuNazev.textContent = props.ku_nazev || 'Neuvedeno';
    detailKuKod.textContent = props.ku_kod ?? 'Neuvedeno';
    detailVymera.textContent = props.vymera !== null && props.vymera !== undefined
        ? `${Number(props.vymera).toLocaleString('cs-CZ')} m²`
        : 'Neuvedeno';
    detailDruhPozemku.textContent = props.druh_pozemku || 'Neuvedeno';
    detailRuianId.textContent = props.ruian_id ?? 'Neuvedeno';

    parcelPanel.classList.add('open');
    parcelPanel.setAttribute('aria-hidden', 'false');
}

function selectParcel(props, layer) {
    // Vrátíme předchozí označenou parcelu do původní barvy
    if (selectedParcelLayer && selectedParcelLayer !== layer) {
        selectedParcelLayer.setStyle(PARCEL_DEFAULT_STYLE);
    }

    selectedParcel = props;
    selectedParcelLayer = layer;

    // Zvýrazníme novou parcelu černě a vytáhneme její okraj nad sousední
    layer.setStyle(PARCEL_SELECTED_STYLE);
    layer.bringToFront();

    // Aktualizujeme i styl KÚ (pro případ následného oddálení)
    kuLayer.resetStyle();

    // Vyjede okénko nebo se v něm rovnou přepíšou údaje
    openParcelPanel(props);
}

function clearParcelSelection() {
    parcelPanel.classList.remove('open');
    parcelPanel.setAttribute('aria-hidden', 'true');

    if (selectedParcelLayer) {
        selectedParcelLayer.setStyle(PARCEL_DEFAULT_STYLE);
    }

    selectedParcel = null;
    selectedParcelLayer = null;

    // Zhasne i případné černě zvýrazněné katastrální území v oddáleném pohledu
    kuLayer.resetStyle();
}

closePanelBtn.addEventListener('click', clearParcelSelection);

// 5. Vrstva pro vykreslení hranic parcel
const parcelsLayer = L.geoJSON(null, {
    style: PARCEL_DEFAULT_STYLE,
    onEachFeature: (feature, layer) => {
        const props = feature.properties;
        loadedParcels.set(props.ruian_id, layer);

        // Pokud se po oddálení nebo posunu znovu načte už vybraná parcela, rovnou ji obarvíme černě
        if (selectedParcel && props.ruian_id === selectedParcel.ruian_id) {
            selectedParcelLayer = layer;
            layer.setStyle(PARCEL_SELECTED_STYLE);
            layer.bringToFront();
        }

        layer.on('click', (e) => {
            L.DomEvent.stopPropagation(e);
            selectParcel(props, layer);
        });
    }
}).addTo(map);

// 6. Vrstva katastrálních území
const kuLayer = L.geoJSON(null, {
    smoothFactor: 1.5,
    style: styleKuFeature,
    onEachFeature: (feature, layer) => {
        const { ku_nazev, pocet_parcel } = feature.properties;
        layer.bindTooltip(`${ku_nazev} (${pocet_parcel} parcel)`, { sticky: true });

        layer.on('mouseover', () => {
            if (map.getZoom() < PARCEL_MIN_ZOOM) {
                const isSelectedKu = selectedParcel && selectedParcel.ku_nazev === ku_nazev;
                layer.setStyle({
                    fillOpacity: isSelectedKu ? 0.45 : 0.28
                });
            }
        });

        layer.on('mouseout', () => {
            kuLayer.resetStyle(layer);
        });

        layer.on('click', () => {
            if (map.getZoom() < PARCEL_MIN_ZOOM) {
                map.fitBounds(layer.getBounds(), { maxZoom: PARCEL_MIN_ZOOM });
            }
        });
    }
}).addTo(map);

function styleKuFeature(feature) {
    const isDetailZoom = map.getZoom() >= PARCEL_MIN_ZOOM;

    // Detailní pohled (zoom 16+): tlustší přerušovaná dělicí čára
    if (isDetailZoom) {
        return {
            color: '#0f172a',
            weight: 3.5,
            opacity: 0.85,
            dashArray: '8, 6',
            lineCap: 'round',
            fill: false
        };
    }

    // Oddálený přehled: pokud je vybraná parcela z tohoto KÚ, zbarví se celé území černě
    const isSelectedKu = selectedParcel && feature && feature.properties.ku_nazev === selectedParcel.ku_nazev;
    if (isSelectedKu) {
        return {
            color: '#0f172a',
            weight: 3,
            opacity: 1,
            dashArray: null,
            fill: true,
            fillColor: '#0f172a',
            fillOpacity: 0.35
        };
    }

    // Běžný stav oddáleného přehledu
    return {
        color: '#2790CF',
        weight: 2,
        opacity: 1,
        dashArray: null,
        fill: true,
        fillColor: '#2790CF',
        fillOpacity: 0.18
    };
}

let lastIsDetailZoom = null;

function updateKuMode() {
    const isDetailZoom = map.getZoom() >= PARCEL_MIN_ZOOM;

    if (isDetailZoom === lastIsDetailZoom) {
        return;
    }
    lastIsDetailZoom = isDetailZoom;

    kuLayer.resetStyle();

    kuLayer.eachLayer((layer) => {
        layer.options.interactive = !isDetailZoom;
        if (isDetailZoom) {
            layer.unbindTooltip();
        } else if (!layer.getTooltip()) {
            const { ku_nazev, pocet_parcel } = layer.feature.properties;
            layer.bindTooltip(`${ku_nazev} (${pocet_parcel} parcel)`, { sticky: true });
        }
    });
}

async function initKatastralniUzemi() {
    const response = await fetch('api.php?type=ku');
    const geojson = await response.json();
    kuLayer.addData(geojson);
    updateKuMode();
}

// Smaže parcely, které jsou mimo obrazovku a její 30% okolí
function pruneFarParcels() {
    const keepBounds = map.getBounds().pad(0.3);

    for (const [id, layer] of loadedParcels.entries()) {
        if (!keepBounds.intersects(layer.getBounds())) {
            if (layer === selectedParcelLayer) {
                selectedParcelLayer = null;
            }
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

// 7. Chytré načítání parcel
async function loadParcels() {
    updateKuMode();

    if (map.getZoom() < PARCEL_MIN_ZOOM) {
        if (currentController) {
            currentController.abort();
        }
        parcelsLayer.clearLayers();
        loadedParcels.clear();
        selectedParcelLayer = null;
        fetchedRects.length = 0;
        return;
    }

    const bounds = map.getBounds();

    // Promažeme parcely, které zůstaly daleko
    pruneFarParcels();

    // Pokud je aktuální výřez celý uvnitř už stažené oblasti, serveru se neptáme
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

initKatastralniUzemi();
loadParcels();
map.on('moveend', scheduleLoadParcels);