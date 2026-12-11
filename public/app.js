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

// 2. Inicializace mapy (vypneme výchozí zoom, abychom ho mohli dát až pod vrstvy)
const map = L.map('map', {
    preferCanvas: true,
    zoomControl: false,
    layers: [klasickaMapa]
}).setView([50.4372, 15.3518], 13);

// 3. Přepínač mapových podkladů (vlevo nahoře nad +), zoom a měřítko
L.control.layers({
    'Klasická mapa': klasickaMapa,
    'Letecká mapa': leteckaMapa
}, null, {
    position: 'topleft'
}).addTo(map);

L.control.zoom({
    position: 'topleft'
}).addTo(map);

L.control.scale({
    imperial: false
}).addTo(map);

const PARCEL_MIN_ZOOM = 16;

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
const loadedParcels = new Map();
const fetchedRects = [];
let fetchTimer = null;
let currentController = null;

let selectedParcel = null;
let selectedParcelLayer = null;

// Prvky pravého vysouvacího panelu
const parcelPanel = document.getElementById('parcel-panel');
const closePanelBtn = document.getElementById('close-panel-btn');
const detailParcelniCislo = document.getElementById('detail-parcelni-cislo');
const detailKuNazev = document.getElementById('detail-ku-nazev');
const detailKuKod = document.getElementById('detail-ku-kod');
const detailVymera = document.getElementById('detail-vymera');
const detailDruhPozemku = document.getElementById('detail-druh-pozemku');
const detailRuianId = document.getElementById('detail-ruian-id');

const rowZpusobVyuziti = document.getElementById('row-zpusob-vyuziti');
const detailZpusobVyuziti = document.getElementById('detail-zpusob-vyuziti');
const rowZpusobOchrany = document.getElementById('row-zpusob-ochrany');
const detailZpusobOchrany = document.getElementById('detail-zpusob-ochrany');
const rowBpej = document.getElementById('row-bpej');
const detailBpej = document.getElementById('detail-bpej');
const rowPlatiOd = document.getElementById('row-plati-od');
const detailPlatiOd = document.getElementById('detail-plati-od');

const buildingSection = document.getElementById('building-section');
const buildingList = document.getElementById('building-list');

L.DomEvent.disableClickPropagation(parcelPanel);
L.DomEvent.disableScrollPropagation(parcelPanel);

function setOptionalRow(rowEl, valueEl, value) {
    if (value) {
        valueEl.textContent = value;
        rowEl.classList.remove('hidden');
    } else {
        valueEl.textContent = '–';
        rowEl.classList.add('hidden');
    }
}

function renderBuildings(budovy) {
    buildingList.innerHTML = '';

    if (!Array.isArray(budovy) || budovy.length === 0) {
        buildingSection.classList.add('hidden');
        return;
    }

    budovy.forEach((b) => {
        const card = document.createElement('div');
        card.className = 'building-card';

        if (Array.isArray(b.adresy) && b.adresy.length > 0) {
            b.adresy.forEach((adr) => {
                const addrEl = document.createElement('div');
                addrEl.className = 'building-address';
                addrEl.textContent = adr;
                card.appendChild(addrEl);
            });
        } else if (b.cislo_budovy) {
            const titleEl = document.createElement('div');
            titleEl.className = 'building-address';
            titleEl.textContent = `Budova ${b.cislo_budovy}`;
            card.appendChild(titleEl);
        }

        const metaParts = [];
        if (b.cislo_budovy && Array.isArray(b.adresy) && b.adresy.length > 0) {
            metaParts.push(b.cislo_budovy);
        }
        if (b.vyuziti) {
            metaParts.push(b.vyuziti);
        }
        if (b.pocet_podlazi) {
            metaParts.push(`${b.pocet_podlazi} podlaží`);
        }
        if (b.pocet_bytu !== null && b.pocet_bytu !== undefined && b.pocet_bytu > 0) {
            metaParts.push(`${b.pocet_bytu} bytů`);
        }
        if (b.zastavena_plocha) {
            metaParts.push(`zast. plocha ${Number(b.zastavena_plocha).toLocaleString('cs-CZ')} m²`);
        }
        if (b.rok_dokonceni) {
            metaParts.push(`dokončeno ${b.rok_dokonceni}`);
        }

        if (metaParts.length > 0) {
            const metaEl = document.createElement('div');
            metaEl.className = 'building-meta';
            metaEl.textContent = metaParts.join(' • ');
            card.appendChild(metaEl);
        }

        buildingList.appendChild(card);
    });

    buildingSection.classList.remove('hidden');
}

function openParcelPanel(props) {
    detailParcelniCislo.textContent = props.parcelni_cislo || 'Neuvedeno';
    detailKuNazev.textContent = props.ku_nazev || 'Neuvedeno';
    detailKuKod.textContent = props.ku_kod ?? 'Neuvedeno';
    detailVymera.textContent = props.vymera !== null && props.vymera !== undefined
        ? `${Number(props.vymera).toLocaleString('cs-CZ')} m²`
        : 'Neuvedeno';
    detailDruhPozemku.textContent = props.druh_pozemku || 'Neuvedeno';
    detailRuianId.textContent = props.ruian_id ?? 'Neuvedeno';

    setOptionalRow(rowZpusobVyuziti, detailZpusobVyuziti, props.zpusob_vyuziti);
    setOptionalRow(rowZpusobOchrany, detailZpusobOchrany, props.zpusob_ochrany);
    setOptionalRow(rowBpej, detailBpej, props.bpej);
    setOptionalRow(rowPlatiOd, detailPlatiOd, props.plati_od);
    renderBuildings(props.budovy);

    parcelPanel.classList.add('open');
    parcelPanel.setAttribute('aria-hidden', 'false');
}

function selectParcel(props, layer) {
    if (selectedParcelLayer && selectedParcelLayer !== layer) {
        selectedParcelLayer.setStyle(PARCEL_DEFAULT_STYLE);
    }

    selectedParcel = props;
    selectedParcelLayer = layer;

    layer.setStyle(PARCEL_SELECTED_STYLE);
    layer.bringToFront();

    kuLayer.resetStyle();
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

    kuLayer.resetStyle();
}

closePanelBtn.addEventListener('click', clearParcelSelection);

// 5. Vrstva pro vykreslení hranic parcel
const parcelsLayer = L.geoJSON(null, {
    style: PARCEL_DEFAULT_STYLE,
    onEachFeature: (feature, layer) => {
        const props = feature.properties;
        loadedParcels.set(props.ruian_id, layer);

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
    pruneFarParcels();

    if (fetchedRects.some(rect => rect.contains(bounds))) {
        return;
    }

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

        const newFeatures = geojson.features.filter(
            f => !loadedParcels.has(f.properties.ruian_id)
        );

        if (newFeatures.length > 0) {
            parcelsLayer.addData({
                type: 'FeatureCollection',
                features: newFeatures
            });
        }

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

function scheduleLoadParcels() {
    clearTimeout(fetchTimer);
    fetchTimer = setTimeout(loadParcels, 150);
}

initKatastralniUzemi();
loadParcels();
map.on('moveend', scheduleLoadParcels);