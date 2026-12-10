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

// 2. Inicializace mapy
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
const DEG2RAD = Math.PI / 180;
const INV_4PI = 1 / (4 * Math.PI);

let activeKuNazev = null;
let activeKuParcels = [];
let extraParcels = [];
let wasHighZoom = false;

// Přepočet GPS [lng, lat] na normalizované Mercator souřadnice [0..1] – provede se jen JEDNOU při stažení
function prepareFeatures(features) {
    return features.map((f) => {
        let minMx = 1, maxMx = 0, minMy = 1, maxMy = 0;
        const geom = f.geometry;
        const rawPolygons = geom.type === 'Polygon' ? [geom.coordinates] : geom.coordinates;

        const mercatorPolygons = rawPolygons.map((poly) =>
            poly.map((ring) =>
                ring.map((pt) => {
                    const mx = (pt[0] + 180) / 360;
                    const sin = Math.sin(pt[1] * DEG2RAD);
                    const my = 0.5 - Math.log((1 + sin) / (1 - sin)) * INV_4PI;

                    if (mx < minMx) minMx = mx;
                    if (mx > maxMx) maxMx = mx;
                    if (my < minMy) minMy = my;
                    if (my > maxMy) maxMy = my;

                    return [mx, my];
                })
            )
        );

        return {
            properties: f.properties,
            polygons: mercatorPolygons,
            minMx,
            maxMx,
            minMy,
            maxMy
        };
    });
}

// 3. Asynchronní dlaždicová vrstva – kreslí na pozadí bez zamrzání myši a přeskakuje sub-pixelové detaily
const ParcelsTileLayer = L.GridLayer.extend({
    createTile: function (coords, done) {
        const tile = document.createElement('canvas');
        const size = this.getTileSize();
        const dpr = window.devicePixelRatio || 1;
        tile.width = size.x * dpr;
        tile.height = size.y * dpr;

        const hasActive = activeKuParcels.length > 0;
        const hasExtra = coords.z > DETAIL_ZOOM && extraParcels.length > 0;

        if (!hasActive && !hasExtra) {
            setTimeout(() => done(null, tile), 0);
            return tile;
        }

        const key = this._tileCoordsToKey(coords);

        setTimeout(() => {
            // Pokud uživatel mezitím odzoomoval jinam, dlaždici vůbec nekreslíme
            if (!this._map || !this._tiles[key]) {
                return;
            }

            const ctx = tile.getContext('2d');
            ctx.scale(dpr, dpr);

            const worldSize = 256 * Math.pow(2, coords.z);
            const nwX = coords.x * 256;
            const nwY = coords.y * 256;

            const padM = 3 / worldSize;
            const minMx = nwX / worldSize - padM;
            const maxMx = (nwX + 256) / worldSize + padM;
            const minMy = nwY / worldSize - padM;
            const maxMy = (nwY + 256) / worldSize + padM;

            // Body blíže než 1.2 px od sebe se při oddálení sloučí
            const minDeltaM = 1.2 / worldSize;
            const lists = hasExtra ? [activeKuParcels, extraParcels] : [activeKuParcels];

            ctx.beginPath();

            for (let l = 0; l < lists.length; l++) {
                const list = lists[l];
                for (let i = 0; i < list.length; i++) {
                    const item = list[i];
                    if (
                        item.maxMx < minMx ||
                        item.minMx > maxMx ||
                        item.maxMy < minMy ||
                        item.minMy > maxMy
                    ) {
                        continue;
                    }

                    // Pokud je celá parcela na obrazovce menší než 1.5 px, vykreslí se jako jednoduchý bod
                    if ((item.maxMx - item.minMx) < minDeltaM && (item.maxMy - item.minMy) < minDeltaM) {
                        ctx.rect(item.minMx * worldSize - nwX, item.minMy * worldSize - nwY, 1.5, 1.5);
                        continue;
                    }

                    const polygons = item.polygons;
                    for (let p = 0; p < polygons.length; p++) {
                        const rings = polygons[p];
                        for (let r = 0; r < rings.length; r++) {
                            const ring = rings[r];
                            const len = ring.length;
                            let lastMx = -1;
                            let lastMy = -1;

                            for (let k = 0; k < len; k++) {
                                const pt = ring[k];
                                const mx = pt[0];
                                const my = pt[1];

                                if (
                                    k > 0 &&
                                    k < len - 1 &&
                                    Math.abs(mx - lastMx) < minDeltaM &&
                                    Math.abs(my - lastMy) < minDeltaM
                                ) {
                                    continue;
                                }

                                lastMx = mx;
                                lastMy = my;
                                const x = mx * worldSize - nwX;
                                const y = my * worldSize - nwY;

                                if (k === 0) {
                                    ctx.moveTo(x, y);
                                } else {
                                    ctx.lineTo(x, y);
                                }
                            }
                        }
                    }
                }
            }

            ctx.fillStyle = 'rgba(39, 144, 207, 0.15)';
            ctx.fill('evenodd');
            ctx.strokeStyle = '#2790CF';
            ctx.lineWidth = coords.z <= 13 ? 0.7 : (coords.z <= 15 ? 1.1 : 1.5);
            ctx.stroke();

            done(null, tile);
        }, 0);

        return tile;
    }
});

const parcelsLayer = new ParcelsTileLayer({ zIndex: 10 }).addTo(map);

// 4. Vrstva katastrálních území (podle ku_nazev)
const kuLayer = L.geoJSON(null, {
    smoothFactor: 1.5,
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

function updateKuInteractivity() {
    const isHighZoom = map.getZoom() > DETAIL_ZOOM;
    kuLayer.eachLayer((layer) => {
        const nazev = layer.feature.properties.ku_nazev;
        const disableHover = isHighZoom || nazev === activeKuNazev;

        if (disableHover) {
            layer.unbindTooltip();
            if (layer._path) {
                layer._path.style.pointerEvents = 'none';
            }
        } else {
            if (!layer.getTooltip()) {
                const props = layer.feature.properties;
                layer.bindTooltip(`${props.ku_nazev} (${props.pocet_parcel} parcel)`, { sticky: true });
            }
            if (layer._path) {
                layer._path.style.pointerEvents = 'auto';
            }
        }
    });
}

async function initKatastralniUzemi() {
    const response = await fetch('api.php?type=ku');
    const geojson = await response.json();
    kuLayer.addData(geojson);
}

// Rozkliknutí konkrétního KÚ
async function selectKu(nazev) {
    activeKuNazev = nazev;
    activeKuParcels = [];
    extraParcels = [];
    parcelsLayer.redraw();
    kuLayer.setStyle(styleKuFeature);
    updateKuInteractivity();

    const response = await fetch('api.php?ku_nazev=' + encodeURIComponent(nazev));
    const geojson = await response.json();
    activeKuParcels = prepareFeatures(geojson.features || []);
    parcelsLayer.redraw();

    if (map.getZoom() > DETAIL_ZOOM) {
        loadExtraParcels();
    }
}

// Načtení parcel ze sousedních KÚ při vysokém přiblížení (> 16)
async function loadExtraParcels() {
    const bounds = map.getBounds();
    const params = new URLSearchParams({
        minLat: bounds.getSouth(),
        maxLat: bounds.getNorth(),
        minLng: bounds.getWest(),
        maxLng: bounds.getEast()
    });

    const response = await fetch('api.php?' + params.toString());
    const geojson = await response.json();

    const filtered = (geojson.features || []).filter(
        (f) => f.properties.ku_nazev !== activeKuNazev
    );
    extraParcels = prepareFeatures(filtered);
    parcelsLayer.redraw();
}

async function handleMapMove() {
    const isHighZoom = map.getZoom() > DETAIL_ZOOM;

    if (!isHighZoom) {
        if (wasHighZoom) {
            wasHighZoom = false;
            extraParcels = [];
            kuLayer.setStyle(styleKuFeature);
            updateKuInteractivity();
            parcelsLayer.redraw();
        }
        return;
    }

    if (!wasHighZoom) {
        wasHighZoom = true;
        kuLayer.setStyle(styleKuFeature);
        updateKuInteractivity();
    }

    await loadExtraParcels();
}

initKatastralniUzemi();
map.on('moveend', handleMapMove);