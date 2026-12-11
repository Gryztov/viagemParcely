<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Mapa parcel – Jičín</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            -webkit-tap-highlight-color: transparent;
        }

        html {
            font-size: clamp(0.8rem, 0.75vw + 0.45dvh, 1.05rem);
            touch-action: manipulation;
        }

        html, body {
            width: 100vw;
            height: 100dvh;
            overflow: hidden;
            overscroll-behavior: none;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }

        #map {
            width: 100%;
            height: 100%;
        }

        .leaflet-top { padding-top: env(safe-area-inset-top, 0rem); }
        .leaflet-left { padding-left: env(safe-area-inset-left, 0rem); }
        .leaflet-right { padding-right: env(safe-area-inset-right, 0rem); }
        .leaflet-bottom { padding-bottom: env(safe-area-inset-bottom, 0rem); }

        /* Levý horní roh: přepínač vrstev + vyhledávač vedle sebe, zoom pod nimi */
        .leaflet-top.leaflet-left {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            max-width: calc(100vw - env(safe-area-inset-right, 0rem) - 0.6rem);
        }

        .leaflet-top.leaflet-left .leaflet-control {
            float: none;
        }

        .leaflet-top.leaflet-left .leaflet-control-zoom {
            flex-basis: 100%;
            width: fit-content;
        }

        .leaflet-control-zoom a {
            width: clamp(1.85rem, 2.5vw, 2.3rem) !important;
            height: clamp(1.85rem, 2.5vw, 2.3rem) !important;
            line-height: clamp(1.85rem, 2.5vw, 2.3rem) !important;
            font-size: clamp(1.05rem, 1.3vw, 1.35rem) !important;
        }

        .leaflet-control-layers-toggle {
            width: clamp(1.85rem, 2.5vw, 2.3rem) !important;
            height: clamp(1.85rem, 2.5vw, 2.3rem) !important;
            background-size: clamp(1.05rem, 1.3vw, 1.3rem) clamp(1.05rem, 1.3vw, 1.3rem) !important;
        }

        .leaflet-control-layers,
        .leaflet-control-scale-line {
            font-size: clamp(0.72rem, 0.8vw, 0.85rem) !important;
        }

        /* Vyhledávání podle adresy vedle tlačítka vrstev */
        .address-search-control {
            position: relative;
            width: clamp(13.5rem, 29vw, 25rem);
            max-width: calc(100vw - 4.5rem - env(safe-area-inset-left, 0rem) - env(safe-area-inset-right, 0rem));
            z-index: 1050;
        }

        .address-search-box {
            display: flex;
            align-items: center;
            width: 100%;
            height: clamp(1.85rem, 2.5vw, 2.3rem);
            background: #ffffff;
            border: 2px solid rgba(0, 0, 0, 0.2);
            background-clip: padding-box;
            border-radius: 0.3rem;
            box-shadow: 0 0.1rem 0.35rem rgba(15, 23, 42, 0.12);
            padding: 0 0.45rem 0 0.65rem;
            gap: 0.3rem;
        }

        .address-search-box:focus-within {
            border-color: #0f172a;
        }

        .address-search-input {
            flex: 1 1 auto;
            min-width: 0;
            height: 100%;
            border: none;
            outline: none;
            background: transparent;
            color: #0f172a;
            font-family: inherit;
            font-size: clamp(0.78rem, 0.88vw, 0.92rem);
        }

        .address-search-input::placeholder {
            color: #64748b;
        }

        .address-search-clear {
            display: none;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            width: 1.45rem;
            height: 1.45rem;
            border: none;
            border-radius: 0.25rem;
            background: transparent;
            color: #64748b;
            font-size: 1.1rem;
            line-height: 1;
            cursor: pointer;
        }

        .address-search-clear.visible {
            display: inline-flex;
        }

        .address-search-clear:hover {
            background: #f1f5f9;
            color: #0f172a;
        }

        .address-suggestions {
            display: none;
            position: absolute;
            top: calc(100% + 0.28rem);
            left: 0;
            right: 0;
            background: #ffffff;
            border: 2px solid rgba(0, 0, 0, 0.2);
            background-clip: padding-box;
            border-radius: 0.4rem;
            box-shadow: 0 0.55rem 1.4rem rgba(15, 23, 42, 0.22);
            /* Výška přesně na 5 položek, další se scrollují */
            max-height: calc(5 * 2.55rem);
            overflow-y: auto;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            z-index: 1200;
        }

        .address-suggestions.open {
            display: block;
        }

        .address-suggestion-item {
            display: flex;
            align-items: center;
            min-height: 2.55rem;
            padding: 0.42rem 0.7rem;
            font-size: clamp(0.76rem, 0.85vw, 0.9rem);
            color: #0f172a;
            border-bottom: thin solid #f1f5f9;
            cursor: pointer;
            line-height: 1.3;
        }

        .address-suggestion-item:last-child {
            border-bottom: none;
        }

        .address-suggestion-item:hover,
        .address-suggestion-item.active {
            background: #f1f5f9;
        }

        .address-suggestion-empty {
            padding: 0.6rem 0.7rem;
            font-size: clamp(0.76rem, 0.85vw, 0.88rem);
            color: #64748b;
        }

        @media (pointer: coarse) {
            .leaflet-control-zoom a {
                width: 2.5rem !important;
                height: 2.5rem !important;
                line-height: 2.5rem !important;
                font-size: 1.35rem !important;
            }

            .leaflet-control-layers-toggle {
                width: 2.6rem !important;
                height: 2.6rem !important;
                background-size: 1.35rem 1.35rem !important;
            }

            .leaflet-control-layers-expanded {
                padding: 0.65rem 0.85rem !important;
                font-size: 0.9rem !important;
            }

            .leaflet-control-layers label {
                padding: 0.25rem 0;
            }

            .address-search-box {
                height: 2.6rem;
            }

            .address-search-input {
                font-size: 0.92rem;
            }

            .address-suggestions {
                max-height: calc(5 * 2.85rem);
            }

            .address-suggestion-item {
                min-height: 2.85rem;
                font-size: 0.88rem;
            }
        }

        #parcel-panel {
            position: fixed;
            top: calc(clamp(3.6rem, 9dvh, 5rem) + env(safe-area-inset-top, 0rem));
            right: calc(clamp(0.6rem, 1.5vw, 1.5rem) + env(safe-area-inset-right, 0rem));
            width: clamp(15rem, 26vw, 22rem);
            max-width: calc(100vw - 2 * clamp(0.6rem, 1.5vw, 1.5rem));
            max-height: calc(100dvh - clamp(4.5rem, 11dvh, 6.5rem) - env(safe-area-inset-top, 0rem) - env(safe-area-inset-bottom, 0rem));
            display: flex;
            flex-direction: column;
            background: #ffffff;
            color: #0f172a;
            border-radius: 0.8rem;
            box-shadow: 0 0.6rem 1.8rem rgba(15, 23, 42, 0.24);
            border: thin solid #e2e8f0;
            z-index: 1100;
            overflow: hidden;

            transform: translateX(calc(100% + 3vw));
            opacity: 0;
            pointer-events: none;
            transition: transform 0.32s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.25s ease;
        }

        #parcel-panel.open {
            transform: translateX(0);
            opacity: 1;
            pointer-events: auto;
        }

        .panel-header {
            position: relative;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: clamp(0.65rem, 1.4dvh, 0.95rem) clamp(0.85rem, 1.4vw, 1.1rem);
            background: #0f172a;
            color: #ffffff;
        }

        .panel-header h2 {
            font-size: clamp(0.9rem, 1.05vw, 1.05rem);
            font-weight: 600;
            letter-spacing: 0.015em;
        }

        #close-panel-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 2.2rem;
            min-height: 2.2rem;
            background: transparent;
            border: none;
            color: #cbd5e1;
            font-size: clamp(1.3rem, 1.6vw, 1.55rem);
            line-height: 1;
            cursor: pointer;
            border-radius: 0.45rem;
            transition: background 0.15s ease, color 0.15s ease;
        }

        #close-panel-btn:hover,
        #close-panel-btn:active {
            background: rgba(255, 255, 255, 0.16);
            color: #ffffff;
        }

        .panel-body {
            flex: 1 1 auto;
            overflow-y: auto;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            padding: clamp(0.7rem, 1.5dvh, 1rem) clamp(0.85rem, 1.4vw, 1.1rem);
            display: flex;
            flex-direction: column;
            gap: clamp(0.5rem, 1.1dvh, 0.8rem);
        }

        .info-row {
            display: flex;
            flex-direction: column;
            gap: 0.15em;
            padding-bottom: clamp(0.45rem, 0.9dvh, 0.65rem);
            border-bottom: thin solid #f1f5f9;
        }

        .info-row.hidden {
            display: none;
        }

        .info-row:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .info-label {
            font-size: clamp(0.66rem, 0.75vw, 0.76rem);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
        }

        .info-value {
            font-size: clamp(0.85rem, 0.95vw, 1rem);
            font-weight: 500;
            color: #0f172a;
            word-break: break-word;
        }

        .building-section {
            margin-top: 0.15rem;
            padding: 0.65rem 0.75rem;
            background: #f8fafc;
            border: thin solid #e2e8f0;
            border-radius: 0.55rem;
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .building-section.hidden {
            display: none;
        }

        .building-section-title {
            font-size: clamp(0.68rem, 0.78vw, 0.78rem);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #0f172a;
        }

        .building-card {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
            padding-top: 0.45rem;
            border-top: thin solid #e2e8f0;
        }

        .building-card:first-of-type {
            padding-top: 0;
            border-top: none;
        }

        .building-address {
            font-size: clamp(0.85rem, 0.95vw, 0.98rem);
            font-weight: 600;
            color: #0f172a;
        }

        .building-meta {
            font-size: clamp(0.75rem, 0.84vw, 0.86rem);
            color: #475569;
            line-height: 1.4;
        }

        @media (max-width: 44rem) {
            #parcel-panel {
                top: auto;
                bottom: 0;
                left: 0;
                right: 0;
                width: 100vw;
                max-width: 100vw;
                max-height: 56dvh;
                border-radius: 1.1rem 1.1rem 0 0;
                border-left: none;
                border-right: none;
                border-bottom: none;
                box-shadow: 0 -0.5rem 1.6rem rgba(15, 23, 42, 0.25);
                transform: translateY(105%);
            }

            #parcel-panel.open {
                transform: translateY(0);
            }

            .panel-header {
                padding: 1rem 1rem 0.7rem 1rem;
            }

            .panel-header::before {
                content: "";
                position: absolute;
                top: 0.38rem;
                left: 50%;
                transform: translateX(-50%);
                width: 2.4rem;
                height: 0.22rem;
                border-radius: 1rem;
                background: rgba(255, 255, 255, 0.35);
            }

            .panel-header h2 {
                font-size: 1rem;
            }

            .panel-body {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 0.65rem 0.9rem;
                padding: 0.85rem 1rem calc(0.9rem + env(safe-area-inset-bottom, 0rem)) 1rem;
            }

            .info-row {
                padding-bottom: 0.5rem;
            }

            .info-row.full-width,
            .building-section {
                grid-column: 1 / -1;
            }

            .info-label {
                font-size: 0.68rem;
            }

            .info-value {
                font-size: 0.92rem;
            }
        }
    </style>
</head>
<body>
    <div id="map"></div>

    <aside id="parcel-panel" aria-hidden="true">
        <div class="panel-header">
            <h2>Detail parcely</h2>
            <button id="close-panel-btn" type="button" title="Zavřít detail">&times;</button>
        </div>
        <div class="panel-body">
            <div class="info-row">
                <span class="info-label">Parcelní číslo</span>
                <span class="info-value" id="detail-parcelni-cislo">–</span>
            </div>
            <div class="info-row">
                <span class="info-label">Výměra</span>
                <span class="info-value" id="detail-vymera">–</span>
            </div>
            <div class="info-row">
                <span class="info-label">Katastrální území</span>
                <span class="info-value" id="detail-ku-nazev">–</span>
            </div>
            <div class="info-row">
                <span class="info-label">Kód KÚ</span>
                <span class="info-value" id="detail-ku-kod">–</span>
            </div>
            <div class="info-row full-width">
                <span class="info-label">Druh pozemku</span>
                <span class="info-value" id="detail-druh-pozemku">–</span>
            </div>
            <div class="info-row full-width hidden" id="row-zpusob-vyuziti">
                <span class="info-label">Způsob využití</span>
                <span class="info-value" id="detail-zpusob-vyuziti">–</span>
            </div>
            <div class="info-row full-width hidden" id="row-zpusob-ochrany">
                <span class="info-label">Ochrana pozemku</span>
                <span class="info-value" id="detail-zpusob-ochrany">–</span>
            </div>
            <div class="info-row full-width hidden" id="row-bpej">
                <span class="info-label">Bonita půdy (BPEJ)</span>
                <span class="info-value" id="detail-bpej">–</span>
            </div>
            <div class="info-row hidden" id="row-plati-od">
                <span class="info-label">Platnost od</span>
                <span class="info-value" id="detail-plati-od">–</span>
            </div>
            <div class="info-row">
                <span class="info-label">RÚIAN ID</span>
                <span class="info-value" id="detail-ruian-id">–</span>
            </div>

            <div class="building-section hidden" id="building-section">
                <div class="building-section-title">Stavba a adresa</div>
                <div id="building-list"></div>
            </div>
        </div>
    </aside>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="app.js"></script>
</body>
</html>