// 1. Definice mapových podkladů (klasická + letecká) s podporou zoomu 20
const klasickaMapa = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxNativeZoom: 19,
    maxZoom: 20,
    attribution: '&copy; OpenStreetMap contributors'
});

const leteckaMapa = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
    maxNativeZoom: 18,
    maxZoom: 20,
    attribution: '&copy; Esri, Maxar, Earthstar Geographics'
});

// 2. Inicializace mapy
const map = L.map('map', {
    preferCanvas: true,
    zoomControl: false,
    maxZoom: 20,
    layers: [klasickaMapa]
}).setView([50.4372, 15.3518], 13);

const MOBILE_MEDIA_QUERY = '(max-width: 44rem)';
const DESKTOP_PARCEL_MIN_ZOOM = 16;
const MOBILE_PARCEL_MIN_ZOOM = 15;
const BRAND_PRIMARY = '#2093D5';

function isMobileViewport() {
    return window.matchMedia(MOBILE_MEDIA_QUERY).matches;
}

function getParcelMinZoom() {
    return isMobileViewport() ? MOBILE_PARCEL_MIN_ZOOM : DESKTOP_PARCEL_MIN_ZOOM;
}

function getSearchTargetZoom(itemType) {
    const mobileOffset = isMobileViewport() ? 1 : 0;
    return (itemType === 'parcel' ? 18 : 20) - mobileOffset;
}

// Stav aktivního filtru pozemků (výchozí: bez filtru, výměra 0 až ∞)
const activeFilter = {
    druhy: new Set(),
    minArea: 0,
    maxArea: null // null = nekonečno (∞)
};

function isFilterActive() {
    return activeFilter.druhy.size > 0 || activeFilter.minArea > 0 || activeFilter.maxArea !== null;
}

function getActiveFilterCount() {
    let count = activeFilter.druhy.size;
    if (activeFilter.minArea > 0 || activeFilter.maxArea !== null) {
        count += 1;
    }
    return count;
}

function parcelMatchesFilter(props) {
    if (!isFilterActive()) return true;

    if (activeFilter.druhy.size > 0) {
        const druh = (props.druh_pozemku || '').trim();
        if (!activeFilter.druhy.has(druh)) {
            return false;
        }
    }

    const area = props.vymera !== null && props.vymera !== undefined ? Number(props.vymera) : null;
    if (activeFilter.minArea > 0) {
        if (area === null || area < activeFilter.minArea) return false;
    }
    if (activeFilter.maxArea !== null) {
        if (area === null || area > activeFilter.maxArea) return false;
    }

    return true;
}

const PARCEL_DEFAULT_STYLE = {
    color: BRAND_PRIMARY,
    weight: 1.5,
    opacity: 1,
    fillColor: BRAND_PRIMARY,
    fillOpacity: 0.14
};

const PARCEL_FILTER_MATCH_STYLE = {
    color: BRAND_PRIMARY,
    weight: 1.9,
    opacity: 1,
    fillColor: BRAND_PRIMARY,
    fillOpacity: 0.32
};

const PARCEL_FILTER_MUTED_STYLE = {
    color: '#64748b',
    weight: 1.1,
    opacity: 0.65,
    fillColor: '#64748b',
    fillOpacity: 0.24
};

const PARCEL_SELECTED_STYLE = {
    color: '#0f172a',
    weight: 3,
    opacity: 1,
    fillColor: '#0f172a',
    fillOpacity: 0.45
};

function getParcelBaseStyle(props) {
    if (!isFilterActive()) {
        return PARCEL_DEFAULT_STYLE;
    }
    return parcelMatchesFilter(props) ? PARCEL_FILTER_MATCH_STYLE : PARCEL_FILTER_MUTED_STYLE;
}

// 3. Horní lišta (vyhledávač + čtvercový filtr), přepínač mapy vlevo dole, měřítko + zoom vpravo dole
const TopLeftSearchFilterControl = L.Control.extend({
    options: { position: 'topleft' },
    onAdd() {
        const container = L.DomUtil.create('div', 'leaflet-control top-left-bar');
        container.innerHTML = `
            <div class="address-search-control">
                <div class="address-search-box">
                    <svg class="address-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                    <input
                        type="text"
                        class="address-search-input"
                        id="address-search-input"
                        placeholder="Hledat adresu nebo parcelu (např. Dlouhá 1, 1852/2)..."
                        autocomplete="off"
                        spellcheck="false"
                        aria-label="Hledat adresu nebo parcelu"
                    />
                    <button type="button" class="address-search-clear" id="address-search-clear" title="Vymazat">&times;</button>
                </div>
                <div class="address-suggestions" id="address-suggestions" role="listbox"></div>
            </div>

            <div class="parcel-filter-control" id="parcel-filter-control">
                <button type="button" class="parcel-filter-btn" id="parcel-filter-btn" title="Filtrovat pozemky" aria-label="Filtrovat pozemky" aria-expanded="false">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="4" y1="6" x2="20" y2="6"></line>
                        <line x1="7" y1="12" x2="17" y2="12"></line>
                        <line x1="10" y1="18" x2="14" y2="18"></line>
                    </svg>
                    <span class="filter-active-badge" id="filter-active-badge">0</span>
                </button>

                <div class="parcel-filter-popover" id="parcel-filter-popover" role="dialog" aria-label="Filtr pozemků">
                    <div class="filter-popover-header">
                        <span class="filter-popover-title">Filtr pozemků</span>
                        <button type="button" class="filter-popover-close" id="filter-popover-close" title="Zavřít filtr">&times;</button>
                    </div>

                    <div class="filter-popover-body">
                        <div class="filter-section">
                            <div class="filter-section-head">
                                <span class="filter-section-label">Druh pozemku</span>
                            </div>
                            <div class="filter-checkbox-list" id="filter-checkbox-list">
                                <div class="address-suggestion-empty">Načítání druhů pozemků…</div>
                            </div>
                        </div>

                        <div class="filter-section">
                            <div class="filter-section-head">
                                <span class="filter-section-label">Výměra pozemku</span>
                                <span class="filter-area-summary" id="filter-area-summary">0 m² – ∞</span>
                            </div>

                            <div class="dual-range-wrap">
                                <div class="dual-range-track"></div>
                                <div class="dual-range-fill" id="dual-range-fill"></div>
                                <input type="range" class="dual-range-input" id="filter-range-min" min="0" max="1000" value="0" aria-label="Minimální výměra posuvník">
                                <input type="range" class="dual-range-input" id="filter-range-max" min="0" max="1000" value="1000" aria-label="Maximální výměra posuvník">
                            </div>

                            <div class="area-inputs-grid">
                                <div class="area-input-field">
                                    <label for="filter-input-min">Výměra od</label>
                                    <div class="area-input-box">
                                        <input type="number" id="filter-input-min" min="0" step="1" value="0" placeholder="0">
                                        <span class="area-input-unit">m²</span>
                                    </div>
                                </div>
                                <div class="area-input-field">
                                    <label for="filter-input-max">Výměra do</label>
                                    <div class="area-input-box">
                                        <input type="number" id="filter-input-max" min="0" step="1" value="" placeholder="∞">
                                        <span class="area-input-unit">m²</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="filter-popover-footer">
                        <button type="button" class="filter-btn-reset" id="filter-btn-reset">Reset</button>
                        <button type="button" class="filter-btn-apply" id="filter-btn-apply">Aplikovat</button>
                    </div>
                </div>
            </div>
        `;
        L.DomEvent.disableClickPropagation(container);
        L.DomEvent.disableScrollPropagation(container);
        return container;
    }
});
new TopLeftSearchFilterControl().addTo(map);

// Čtvercový přepínač mezi klasickou a leteckou mapou
let isAerialActive = false;

const LayerToggleControl = L.Control.extend({
    options: { position: 'bottomleft' },
    onAdd() {
        const container = L.DomUtil.create('div', 'leaflet-control layer-toggle-control');
        const btn = L.DomUtil.create('button', 'layer-toggle-btn', container);
        btn.type = 'button';
        btn.dataset.activeLayer = 'classic';
        btn.title = 'Přepnout na leteckou mapu';
        btn.setAttribute('aria-label', 'Přepnout na leteckou mapu');
        btn.innerHTML = '<span class="layer-toggle-icon" aria-hidden="true"></span>';

        L.DomEvent.disableClickPropagation(container);
        L.DomEvent.disableScrollPropagation(container);

        btn.addEventListener('click', () => {
            isAerialActive = !isAerialActive;

            if (isAerialActive) {
                map.removeLayer(klasickaMapa);
                map.addLayer(leteckaMapa);
                btn.dataset.activeLayer = 'aerial';
                btn.title = 'Přepnout na klasickou mapu';
                btn.setAttribute('aria-label', 'Přepnout na klasickou mapu');
            } else {
                map.removeLayer(leteckaMapa);
                map.addLayer(klasickaMapa);
                btn.dataset.activeLayer = 'classic';
                btn.title = 'Přepnout na leteckou mapu';
                btn.setAttribute('aria-label', 'Přepnout na leteckou mapu');
            }
        });

        return container;
    }
});
new LayerToggleControl().addTo(map);

L.control.scale({
    position: 'bottomright',
    imperial: false
}).addTo(map);

L.control.zoom({
    position: 'bottomright'
}).addTo(map);

// 4. Paměť vykreslených parcel, stažených oblastí a aktuálně vybrané parcely
const loadedParcels = new Map();
const fetchedRects = [];
let fetchTimer = null;
let currentController = null;

let selectedParcel = null;
let selectedParcelLayer = null;

// Prvky pravého / spodního vysouvacího panelu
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
            const sortedAdresy = [...b.adresy].sort((a, c) =>
                String(a).localeCompare(String(c), 'cs', { numeric: true })
            );
            sortedAdresy.forEach((adr) => {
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
        selectedParcelLayer.setStyle(getParcelBaseStyle(selectedParcelLayer.feature.properties));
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
        selectedParcelLayer.setStyle(getParcelBaseStyle(selectedParcelLayer.feature.properties));
    }

    selectedParcel = null;
    selectedParcelLayer = null;

    kuLayer.resetStyle();
}

closePanelBtn.addEventListener('click', clearParcelSelection);

// 4b. Logika filtru pozemků (druh pozemku + dvojitý slider výměry 0 až ∞)
const filterBtn = document.getElementById('parcel-filter-btn');
const filterBadge = document.getElementById('filter-active-badge');
const filterPopover = document.getElementById('parcel-filter-popover');
const filterCloseBtn = document.getElementById('filter-popover-close');
const filterCheckboxList = document.getElementById('filter-checkbox-list');
const filterAreaSummary = document.getElementById('filter-area-summary');
const rangeMinEl = document.getElementById('filter-range-min');
const rangeMaxEl = document.getElementById('filter-range-max');
const rangeFillEl = document.getElementById('dual-range-fill');
const inputMinEl = document.getElementById('filter-input-min');
const inputMaxEl = document.getElementById('filter-input-max');
const btnFilterReset = document.getElementById('filter-btn-reset');
const btnFilterApply = document.getElementById('filter-btn-apply');

const SLIDER_MAX_STEP = 1000;
const SLIDER_AREA_CAP = 50000; // konec stupnice (krok 999), krok 1000 = ∞

function stepToArea(step) {
    const s = Math.max(0, Math.min(SLIDER_MAX_STEP, Number(step)));
    if (s <= 0) return 0;
    if (s >= SLIDER_MAX_STEP) return null; // nekonečno
    const raw = Math.pow(s / (SLIDER_MAX_STEP - 1), 3) * SLIDER_AREA_CAP;
    if (raw < 100) return Math.round(raw / 5) * 5;
    if (raw < 1000) return Math.round(raw / 25) * 25;
    if (raw < 10000) return Math.round(raw / 100) * 100;
    return Math.round(raw / 500) * 500;
}

function areaToStep(area) {
    if (area === null || area === undefined || area === '') return SLIDER_MAX_STEP;
    const num = Math.max(0, Number(area));
    if (num <= 0) return 0;
    if (num >= SLIDER_AREA_CAP) return SLIDER_MAX_STEP - 1;
    const ratio = Math.pow(num / SLIDER_AREA_CAP, 1 / 3);
    return Math.max(1, Math.min(SLIDER_MAX_STEP - 1, Math.round(ratio * (SLIDER_MAX_STEP - 1))));
}

function updateAreaVisuals() {
    const minStep = Number(rangeMinEl.value);
    const maxStep = Number(rangeMaxEl.value);
    const leftPct = (minStep / SLIDER_MAX_STEP) * 100;
    const rightPct = 100 - (maxStep / SLIDER_MAX_STEP) * 100;

    rangeFillEl.style.left = `${leftPct}%`;
    rangeFillEl.style.right = `${rightPct}%`;

    const minVal = inputMinEl.value !== '' ? Math.max(0, Math.round(Number(inputMinEl.value))) : 0;
    const maxVal = inputMaxEl.value !== '' ? Math.max(0, Math.round(Number(inputMaxEl.value))) : null;

    const minLabel = `${minVal.toLocaleString('cs-CZ')} m²`;
    const maxLabel = maxVal === null ? '∞' : `${maxVal.toLocaleString('cs-CZ')} m²`;
    filterAreaSummary.textContent = `${minLabel} – ${maxLabel}`;
}

rangeMinEl.addEventListener('input', () => {
    let minStep = Number(rangeMinEl.value);
    const maxStep = Number(rangeMaxEl.value);
    if (minStep > maxStep) {
        minStep = maxStep;
        rangeMinEl.value = String(minStep);
    }
    const mapped = stepToArea(minStep);
    inputMinEl.value = mapped === null ? String(SLIDER_AREA_CAP) : String(mapped);
    updateAreaVisuals();
});

rangeMaxEl.addEventListener('input', () => {
    let maxStep = Number(rangeMaxEl.value);
    const minStep = Number(rangeMinEl.value);
    if (maxStep < minStep) {
        maxStep = minStep;
        rangeMaxEl.value = String(maxStep);
    }
    const mapped = stepToArea(maxStep);
    inputMaxEl.value = mapped === null ? '' : String(mapped);
    updateAreaVisuals();
});

inputMinEl.addEventListener('input', () => {
    const raw = inputMinEl.value.trim();
    const num = raw === '' ? 0 : Math.max(0, Math.round(Number(raw)));
    const newMinStep = Math.min(areaToStep(num), Number(rangeMaxEl.value));
    rangeMinEl.value = String(newMinStep);
    updateAreaVisuals();
});

inputMaxEl.addEventListener('input', () => {
    const raw = inputMaxEl.value.trim();
    if (raw === '') {
        rangeMaxEl.value = String(SLIDER_MAX_STEP);
    } else {
        const num = Math.max(0, Math.round(Number(raw)));
        const newMaxStep = Math.max(areaToStep(num), Number(rangeMinEl.value));
        rangeMaxEl.value = String(newMaxStep);
    }
    updateAreaVisuals();
});

function syncFilterDraftFromActive() {
    filterCheckboxList.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
        const checked = activeFilter.druhy.has(cb.value);
        cb.checked = checked;
        cb.closest('.filter-checkbox-item')?.classList.toggle('is-checked', checked);
    });

    inputMinEl.value = String(activeFilter.minArea);
    inputMaxEl.value = activeFilter.maxArea === null ? '' : String(activeFilter.maxArea);
    rangeMinEl.value = String(areaToStep(activeFilter.minArea));
    rangeMaxEl.value = String(areaToStep(activeFilter.maxArea));
    updateAreaVisuals();
}

function updateFilterButtonBadge() {
    const count = getActiveFilterCount();
    if (count > 0) {
        filterBtn.classList.add('has-active');
        filterBadge.textContent = String(count);
        filterBadge.classList.add('visible');
    } else {
        filterBtn.classList.remove('has-active');
        filterBadge.textContent = '0';
        filterBadge.classList.remove('visible');
    }
}

function applyFilterStylesToMap() {
    const matchingLayers = [];

    loadedParcels.forEach((layer) => {
        const props = layer.feature.properties;
        if (selectedParcel && props.ruian_id === selectedParcel.ruian_id) {
            layer.setStyle(PARCEL_SELECTED_STYLE);
            return;
        }
        const style = getParcelBaseStyle(props);
        layer.setStyle(style);
        if (isFilterActive() && parcelMatchesFilter(props)) {
            matchingLayers.push(layer);
        }
    });

    // Zvýrazněné parcely posuneme dopředu, aby jejich obrys nepřekrývaly šedé hranice
    matchingLayers.forEach((layer) => layer.bringToFront());
    if (selectedParcelLayer) {
        selectedParcelLayer.bringToFront();
    }
}

function openFilterPopover() {
    hideSuggestions();
    syncFilterDraftFromActive();
    filterPopover.classList.add('open');
    filterBtn.classList.add('is-open');
    filterBtn.setAttribute('aria-expanded', 'true');
}

function closeFilterPopover() {
    filterPopover.classList.remove('open');
    filterBtn.classList.remove('is-open');
    filterBtn.setAttribute('aria-expanded', 'false');
}

filterBtn.addEventListener('click', () => {
    if (filterPopover.classList.contains('open')) {
        closeFilterPopover();
    } else {
        openFilterPopover();
    }
});

filterCloseBtn.addEventListener('click', closeFilterPopover);

btnFilterApply.addEventListener('click', () => {
    activeFilter.druhy.clear();
    filterCheckboxList.querySelectorAll('input[type="checkbox"]:checked').forEach((cb) => {
        activeFilter.druhy.add(cb.value);
    });

    let minVal = inputMinEl.value.trim() === '' ? 0 : Math.max(0, Math.round(Number(inputMinEl.value)));
    let maxVal = inputMaxEl.value.trim() === '' ? null : Math.max(0, Math.round(Number(inputMaxEl.value)));

    if (maxVal !== null && minVal > maxVal) {
        [minVal, maxVal] = [maxVal, minVal];
        inputMinEl.value = String(minVal);
        inputMaxEl.value = String(maxVal);
    }

    activeFilter.minArea = minVal;
    activeFilter.maxArea = maxVal;

    updateFilterButtonBadge();
    applyFilterStylesToMap();
    closeFilterPopover();

    // Pokud je v poli vyhledávání zadaný dotaz, rovnou aktualizujeme našeptávač podle filtru
    if (searchInput.value.trim().length > 0) {
        fetchAddressSuggestions(searchInput.value, false);
    }
});

btnFilterReset.addEventListener('click', () => {
    activeFilter.druhy.clear();
    activeFilter.minArea = 0;
    activeFilter.maxArea = null;

    syncFilterDraftFromActive();
    updateFilterButtonBadge();
    applyFilterStylesToMap();

    if (searchInput.value.trim().length > 0) {
        fetchAddressSuggestions(searchInput.value, false);
    }
});

async function initFilterMetadata() {
    try {
        const response = await fetch('api.php?type=meta');
        const data = await response.json();
        const druhy = Array.isArray(data.druhy_pozemku) ? data.druhy_pozemku : [];

        filterCheckboxList.innerHTML = '';

        if (druhy.length === 0) {
            filterCheckboxList.innerHTML = '<div class="address-suggestion-empty">Žádné druhy pozemků</div>';
            return;
        }

        druhy.forEach((item) => {
            const label = document.createElement('label');
            label.className = 'filter-checkbox-item';

            const left = document.createElement('span');
            left.className = 'filter-checkbox-left';

            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.value = item.nazev;
            cb.checked = activeFilter.druhy.has(item.nazev);
            if (cb.checked) {
                label.classList.add('is-checked');
            }

            cb.addEventListener('change', () => {
                label.classList.toggle('is-checked', cb.checked);
            });

            const nameSpan = document.createElement('span');
            nameSpan.className = 'filter-checkbox-name';
            nameSpan.textContent = item.nazev;
            nameSpan.title = item.nazev;

            left.appendChild(cb);
            left.appendChild(nameSpan);

            const countSpan = document.createElement('span');
            countSpan.className = 'filter-checkbox-count';
            countSpan.textContent = Number(item.pocet).toLocaleString('cs-CZ');

            label.appendChild(left);
            label.appendChild(countSpan);
            filterCheckboxList.appendChild(label);
        });
    } catch (err) {
        console.error('Chyba při načítání druhů pozemků pro filtr:', err);
        filterCheckboxList.innerHTML = '<div class="address-suggestion-empty">Nepodařilo se načíst seznam</div>';
    }
}

updateAreaVisuals();
initFilterMetadata();

// 5. Logika vyhledávače adres a parcel (respektuje aktivní filtr)
const searchInput = document.getElementById('address-search-input');
const searchClearBtn = document.getElementById('address-search-clear');
const suggestionsBox = document.getElementById('address-suggestions');

let searchTimer = null;
let searchController = null;
let currentSuggestions = [];
let activeSuggestionIndex = -1;

function updateClearButton() {
    if (searchInput.value.trim().length > 0) {
        searchClearBtn.classList.add('visible');
    } else {
        searchClearBtn.classList.remove('visible');
    }
}

function hideSuggestions() {
    suggestionsBox.classList.remove('open');
    activeSuggestionIndex = -1;
}

function setActiveSuggestion(index) {
    const items = suggestionsBox.querySelectorAll('.address-suggestion-item');
    items.forEach((el, idx) => {
        el.classList.toggle('active', idx === index);
    });
    activeSuggestionIndex = index;

    if (index >= 0 && items[index]) {
        items[index].scrollIntoView({ block: 'nearest' });
    }
}

function renderSuggestions(results, usedFilter) {
    currentSuggestions = results;
    activeSuggestionIndex = -1;
    suggestionsBox.innerHTML = '';

    if (usedFilter) {
        const notice = document.createElement('div');
        notice.className = 'address-filter-notice';
        notice.innerHTML = '<span>Výsledky podle filtru</span>';

        const bypassBtn = document.createElement('button');
        bypassBtn.type = 'button';
        bypassBtn.className = 'address-filter-bypass-btn';
        bypassBtn.textContent = 'Hledat bez filtru';
        bypassBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            fetchAddressSuggestions(searchInput.value, false, true);
        });

        notice.appendChild(bypassBtn);
        suggestionsBox.appendChild(notice);
    }

    if (results.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'address-suggestion-empty';
        empty.textContent = usedFilter
            ? 'Žádný pozemek neodpovídá aktivnímu filtru'
            : 'Žádná adresa ani parcela nenalezena';
        suggestionsBox.appendChild(empty);
        suggestionsBox.classList.add('open');
        return;
    }

    results.forEach((item, idx) => {
        const row = document.createElement('div');
        row.className = 'address-suggestion-item';
        row.setAttribute('role', 'option');

        const isParcel = item.type === 'parcel';

        const main = document.createElement('div');
        main.className = 'address-suggestion-main';

        const titleEl = document.createElement('div');
        titleEl.className = 'address-suggestion-title';
        titleEl.textContent = item.title || item.adresa;
        main.appendChild(titleEl);

        if (item.subtitle) {
            const subEl = document.createElement('div');
            subEl.className = 'address-suggestion-sub';
            subEl.textContent = item.subtitle;
            main.appendChild(subEl);
        }

        const badge = document.createElement('span');
        badge.className = 'address-suggestion-badge' + (isParcel ? ' is-parcel' : '');
        if (isParcel) {
            badge.textContent = 'Parcela';
        } else if (item.parcel && item.parcel.parcelni_cislo) {
            badge.textContent = `p. č. ${item.parcel.parcelni_cislo}`;
        } else {
            badge.textContent = 'Adresa';
        }

        row.appendChild(main);
        row.appendChild(badge);

        row.addEventListener('mouseenter', () => setActiveSuggestion(idx));
        row.addEventListener('click', () => goToAddressResult(item));

        suggestionsBox.appendChild(row);
    });

    suggestionsBox.classList.add('open');
}

async function fetchAddressSuggestions(query, autoOpen = true, ignoreFilter = false) {
    const trimmed = query.trim();
    if (!trimmed) {
        currentSuggestions = [];
        hideSuggestions();
        return;
    }

    if (searchController) {
        searchController.abort();
    }
    searchController = new AbortController();

    const params = new URLSearchParams({ q: trimmed });
    const applyFilterToQuery = !ignoreFilter && isFilterActive();

    if (applyFilterToQuery) {
        activeFilter.druhy.forEach((d) => params.append('druhy[]', d));
        if (activeFilter.minArea > 0) {
            params.set('minVymera', String(activeFilter.minArea));
        }
        if (activeFilter.maxArea !== null) {
            params.set('maxVymera', String(activeFilter.maxArea));
        }
    }

    try {
        const response = await fetch('api.php?' + params.toString(), {
            signal: searchController.signal
        });
        const data = await response.json();
        const list = Array.isArray(data.results) ? data.results : [];
        if (autoOpen || suggestionsBox.classList.contains('open')) {
            renderSuggestions(list, applyFilterToQuery);
        } else {
            currentSuggestions = list;
        }
    } catch (err) {
        if (err.name !== 'AbortError') {
            console.error('Chyba při hledání adresy nebo parcely:', err);
        }
    }
}

function getTargetMapCenter(lat, lng, zoom) {
    if (!isMobileViewport()) {
        return L.latLng(lat, lng);
    }

    const mapHeight = map.getSize().y;
    const panelHeight = Math.min(parcelPanel.offsetHeight || mapHeight * 0.5, mapHeight * 0.5);
    const offsetY = panelHeight / 2;

    const targetPoint = map.project([lat, lng], zoom);
    return map.unproject(targetPoint.add([0, offsetY]), zoom);
}

function goToAddressResult(item) {
    searchInput.value = item.adresa;
    updateClearButton();
    hideSuggestions();
    searchInput.blur();

    const parcelProps = item.parcel;
    const existingLayer = loadedParcels.get(parcelProps.ruian_id);

    if (existingLayer) {
        selectParcel(existingLayer.feature.properties, existingLayer);
    } else {
        if (selectedParcelLayer) {
            selectedParcelLayer.setStyle(getParcelBaseStyle(selectedParcelLayer.feature.properties));
            selectedParcelLayer = null;
        }
        selectedParcel = parcelProps;
        kuLayer.resetStyle();
        openParcelPanel(parcelProps);
    }

    const targetZoom = getSearchTargetZoom(item.type);
    const targetCenter = getTargetMapCenter(item.lat, item.lng, targetZoom);
    map.setView(targetCenter, targetZoom);

    clearTimeout(fetchTimer);
    loadParcels();
}

searchInput.addEventListener('input', () => {
    updateClearButton();
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        fetchAddressSuggestions(searchInput.value);
    }, 120);
});

searchInput.addEventListener('focus', () => {
    closeFilterPopover();
    if (searchInput.value.trim().length > 0) {
        fetchAddressSuggestions(searchInput.value);
    }
});

searchInput.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown') {
        if (currentSuggestions.length > 0) {
            e.preventDefault();
            if (!suggestionsBox.classList.contains('open')) {
                suggestionsBox.classList.add('open');
            }
            const next = (activeSuggestionIndex + 1) % currentSuggestions.length;
            setActiveSuggestion(next);
        }
    } else if (e.key === 'ArrowUp') {
        if (currentSuggestions.length > 0) {
            e.preventDefault();
            const prev = activeSuggestionIndex <= 0
                ? currentSuggestions.length - 1
                : activeSuggestionIndex - 1;
            setActiveSuggestion(prev);
        }
    } else if (e.key === 'Enter') {
        e.preventDefault();
        if (currentSuggestions.length > 0) {
            const chosen = activeSuggestionIndex >= 0
                ? currentSuggestions[activeSuggestionIndex]
                : currentSuggestions[0];
            goToAddressResult(chosen);
        } else if (searchInput.value.trim().length > 0) {
            fetchAddressSuggestions(searchInput.value).then(() => {
                if (currentSuggestions.length > 0) {
                    goToAddressResult(currentSuggestions[0]);
                }
            });
        }
    } else if (e.key === 'Escape') {
        hideSuggestions();
    }
});

searchClearBtn.addEventListener('click', () => {
    searchInput.value = '';
    currentSuggestions = [];
    updateClearButton();
    hideSuggestions();
    searchInput.focus();
});

document.addEventListener('click', (e) => {
    if (!e.target.closest('.address-search-control')) {
        hideSuggestions();
    }
    if (!e.target.closest('#parcel-filter-control')) {
        closeFilterPopover();
    }
});

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        closeFilterPopover();
    }
});

// 6. Vrstva pro vykreslení hranic parcel + odložený plynulý hover po zastavení myši
const PARCEL_HOVER_DELAY_MS = 110;

const PARCEL_HOVER_HIDDEN_STYLE = {
    color: BRAND_PRIMARY,
    weight: 2.5,
    opacity: 0,
    fillColor: BRAND_PRIMARY,
    fillOpacity: 0,
    className: 'parcel-hover-highlight'
};

const PARCEL_HOVER_VISIBLE_STYLE = {
    color: BRAND_PRIMARY,
    weight: 2.5,
    opacity: 1,
    fillColor: BRAND_PRIMARY,
    fillOpacity: 0.36,
    className: 'parcel-hover-highlight'
};

const parcelsLayer = L.geoJSON(null, {
    style: (feature) => getParcelBaseStyle(feature.properties),
    interactive: false,
    onEachFeature: (feature, layer) => {
        const props = feature.properties;
        loadedParcels.set(props.ruian_id, layer);

        if (selectedParcel && props.ruian_id === selectedParcel.ruian_id) {
            selectedParcelLayer = layer;
            layer.setStyle(PARCEL_SELECTED_STYLE);
            layer.bringToFront();
        } else if (isFilterActive() && parcelMatchesFilter(props)) {
            layer.bringToFront();
        }
    }
}).addTo(map);

// Samostatná lehká SVG vrstva jen pro jedinou zvýrazněnou parcelu
const hoverHighlightLayer = L.geoJSON(null, {
    renderer: L.svg(),
    interactive: false,
    style: PARCEL_HOVER_HIDDEN_STYLE
}).addTo(map);

let hoverTimer = null;
let hoverFadeOutTimer = null;
let hoveredParcelLayer = null;

function isPointInRing(lng, lat, ring) {
    let inside = false;
    for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
        const xi = ring[i][0], yi = ring[i][1];
        const xj = ring[j][0], yj = ring[j][1];
        const intersect = ((yi > lat) !== (yj > lat)) &&
            (lng < ((xj - xi) * (lat - yi)) / (yj - yi) + xi);
        if (intersect) inside = !inside;
    }
    return inside;
}

function isLatLngInPolygonRings(lng, lat, polygonCoords) {
    if (!Array.isArray(polygonCoords) || polygonCoords.length === 0) return false;
    if (!isPointInRing(lng, lat, polygonCoords[0])) return false;
    for (let i = 1; i < polygonCoords.length; i++) {
        if (isPointInRing(lng, lat, polygonCoords[i])) return false;
    }
    return true;
}

function isLatLngInFeature(latlng, feature) {
    const geom = feature && feature.geometry;
    if (!geom) return false;
    const { lng, lat } = latlng;

    if (geom.type === 'Polygon') {
        return isLatLngInPolygonRings(lng, lat, geom.coordinates);
    }
    if (geom.type === 'MultiPolygon') {
        return geom.coordinates.some((poly) => isLatLngInPolygonRings(lng, lat, poly));
    }
    return false;
}

function findParcelAtLatLng(latlng) {
    if (map.getZoom() < getParcelMinZoom() || loadedParcels.size === 0) {
        return null;
    }

    for (const layer of loadedParcels.values()) {
        if (!layer.getBounds().contains(latlng)) continue;
        if (isLatLngInFeature(latlng, layer.feature)) {
            return layer;
        }
    }
    return null;
}

function showHoverHighlight(layer) {
    clearTimeout(hoverFadeOutTimer);

    if (hoveredParcelLayer === layer) return;
    hoveredParcelLayer = layer;

    map.getContainer().style.cursor = 'pointer';

    if (selectedParcel && layer.feature.properties.ruian_id === selectedParcel.ruian_id) {
        hoverHighlightLayer.clearLayers();
        return;
    }

    hoverHighlightLayer.clearLayers();
    hoverHighlightLayer.addData(layer.feature);
    hoverHighlightLayer.setStyle(PARCEL_HOVER_HIDDEN_STYLE);

    requestAnimationFrame(() => {
        if (hoveredParcelLayer === layer) {
            hoverHighlightLayer.setStyle(PARCEL_HOVER_VISIBLE_STYLE);
        }
    });
}

function clearHoverHighlight(immediate = false) {
    clearTimeout(hoverTimer);
    clearTimeout(hoverFadeOutTimer);

    if (!hoveredParcelLayer) return;
    hoveredParcelLayer = null;
    map.getContainer().style.cursor = '';

    if (immediate) {
        hoverHighlightLayer.clearLayers();
        return;
    }

    hoverHighlightLayer.setStyle(PARCEL_HOVER_HIDDEN_STYLE);
    hoverFadeOutTimer = setTimeout(() => {
        if (!hoveredParcelLayer) {
            hoverHighlightLayer.clearLayers();
        }
    }, 190);
}

map.on('mousemove', (e) => {
    if (map.getZoom() < getParcelMinZoom()) {
        clearHoverHighlight(true);
        return;
    }

    const origTarget = e.originalEvent && e.originalEvent.target;
    if (origTarget && origTarget.closest && origTarget.closest('#parcel-panel, .leaflet-control')) {
        clearHoverHighlight();
        return;
    }

    if (hoveredParcelLayer && isLatLngInFeature(e.latlng, hoveredParcelLayer.feature)) {
        return;
    }

    if (hoveredParcelLayer) {
        clearHoverHighlight();
    }

    clearTimeout(hoverTimer);
    const latlng = e.latlng;
    hoverTimer = setTimeout(() => {
        const hitLayer = findParcelAtLatLng(latlng);
        if (hitLayer) {
            showHoverHighlight(hitLayer);
        }
    }, PARCEL_HOVER_DELAY_MS);
});

map.on('click', (e) => {
    if (map.getZoom() < getParcelMinZoom()) return;

    const hitLayer = findParcelAtLatLng(e.latlng);
    if (hitLayer) {
        clearHoverHighlight(true);
        selectParcel(hitLayer.feature.properties, hitLayer);
    }
});

map.on('mouseout movestart zoomstart', () => {
    clearHoverHighlight(true);
});

// 7. Vrstva katastrálních území s brandovanou hover kartou
function formatParcelCountCz(count) {
    const n = Number(count) || 0;
    const formatted = n.toLocaleString('cs-CZ');
    if (n === 1) return `${formatted} parcela`;
    if (n >= 2 && n <= 4) return `${formatted} parcely`;
    return `${formatted} parcel`;
}

function escapeHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function buildKuTooltipHtml(kuNazev, pocetParcel) {
    return `
        <div class="ku-tooltip-kicker">
            <span class="ku-tooltip-dot"></span>
            <span>Katastrální území</span>
        </div>
        <div class="ku-tooltip-name">${escapeHtml(kuNazev)}</div>
        <div class="ku-tooltip-badge">${formatParcelCountCz(pocetParcel)}</div>
    `;
}

const KU_TOOLTIP_OPTIONS = {
    sticky: true,
    direction: 'top',
    offset: [0, -10],
    opacity: 1,
    className: 'ku-hover-tooltip'
};

const kuLayer = L.geoJSON(null, {
    smoothFactor: 1.5,
    style: styleKuFeature,
    onEachFeature: (feature, layer) => {
        const { ku_nazev, pocet_parcel } = feature.properties;
        layer.bindTooltip(buildKuTooltipHtml(ku_nazev, pocet_parcel), KU_TOOLTIP_OPTIONS);

        layer.on('mouseover', () => {
            if (map.getZoom() < getParcelMinZoom()) {
                const isSelectedKu = selectedParcel && selectedParcel.ku_nazev === ku_nazev;
                layer.setStyle({
                    weight: isSelectedKu ? 3.5 : 2.8,
                    fillOpacity: isSelectedKu ? 0.45 : 0.28
                });
            }
        });

        layer.on('mouseout', () => {
            kuLayer.resetStyle(layer);
        });

        layer.on('click', () => {
            const minZoom = getParcelMinZoom();
            if (map.getZoom() < minZoom) {
                map.fitBounds(layer.getBounds(), { maxZoom: minZoom });
            }
        });
    }
}).addTo(map);

function styleKuFeature(feature) {
    const isDetailZoom = map.getZoom() >= getParcelMinZoom();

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
        color: BRAND_PRIMARY,
        weight: 2,
        opacity: 1,
        dashArray: null,
        fill: true,
        fillColor: BRAND_PRIMARY,
        fillOpacity: 0.16
    };
}

let lastIsDetailZoom = null;

function updateKuMode() {
    const isDetailZoom = map.getZoom() >= getParcelMinZoom();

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
            layer.bindTooltip(buildKuTooltipHtml(ku_nazev, pocet_parcel), KU_TOOLTIP_OPTIONS);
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

// 8. Chytré načítání parcel
async function loadParcels() {
    updateKuMode();

    if (map.getZoom() < getParcelMinZoom()) {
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
            if (isFilterActive()) {
                applyFilterStylesToMap();
            }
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