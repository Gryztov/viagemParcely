<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Mapa parcel – Jičín</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        :root {
            --ctrl-size: clamp(2rem, 2.5vw, 2.35rem);
            --layer-btn-size: clamp(2.85rem, 3.6vw, 3.4rem);
            --ctrl-gap: clamp(0.45rem, 0.8vw, 0.65rem);
        }

        @media (pointer: coarse) {
            :root {
                --ctrl-size: 2.6rem;
                --layer-btn-size: 3.5rem;
                --ctrl-gap: 0.55rem;
            }
        }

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

        /* Odsazení rohů mapy včetně výřezů displeje */
        .leaflet-top.leaflet-left {
            padding-top: calc(var(--ctrl-gap) + env(safe-area-inset-top, 0rem));
            padding-left: calc(var(--ctrl-gap) + env(safe-area-inset-left, 0rem));
        }

        .leaflet-bottom.leaflet-left {
            padding-bottom: calc(var(--ctrl-gap) + env(safe-area-inset-bottom, 0rem));
            padding-left: calc(var(--ctrl-gap) + env(safe-area-inset-left, 0rem));
        }

        .leaflet-top.leaflet-left .leaflet-control,
        .leaflet-bottom.leaflet-left .leaflet-control,
        .leaflet-bottom.leaflet-right .leaflet-control {
            margin: 0 !important;
            float: none !important;
            clear: none !important;
        }

        /* Vlevo nahoře: vyhledávání podle adresy */
        .address-search-control {
            position: relative;
            width: clamp(14rem, 32vw, 26rem);
            max-width: calc(100vw - 2 * var(--ctrl-gap) - env(safe-area-inset-left, 0rem) - env(safe-area-inset-right, 0rem));
            z-index: 1050;
        }

        .address-search-box {
            display: flex;
            align-items: center;
            width: 100%;
            height: calc(var(--ctrl-size) + 4px);
            background: #ffffff !important;
            border: 2px solid rgba(0, 0, 0, 0.2);
            background-clip: padding-box;
            border-radius: 0.35rem;
            box-shadow: 0 0.1rem 0.35rem rgba(15, 23, 42, 0.15);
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
            border: none !important;
            outline: none !important;
            background: transparent !important;
            color: #0f172a;
            font-family: inherit;
            font-size: clamp(0.78rem, 0.88vw, 0.92rem);
        }

        .address-search-input::placeholder {
            color: #64748b;
            opacity: 1;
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

        /* Vlevo dole: čtvercový přepínač mapy s náhledem opačné vrstvy */
        .layer-toggle-btn {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            width: var(--layer-btn-size);
            height: var(--layer-btn-size);
            border: 2px solid #ffffff;
            outline: 2px solid rgba(0, 0, 0, 0.22);
            border-radius: 0.45rem;
            box-shadow: 0 0.2rem 0.6rem rgba(15, 23, 42, 0.26);
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            cursor: pointer;
            overflow: hidden;
            transition: transform 0.14s ease, box-shadow 0.14s ease;
        }

        .layer-toggle-btn:hover {
            transform: scale(1.04);
            box-shadow: 0 0.3rem 0.8rem rgba(15, 23, 42, 0.34);
        }

        .layer-toggle-btn:active {
            transform: scale(0.97);
        }

        /* Zvolená klasická mapa -> tlačítko ukazuje satelitní náhled */
        .layer-toggle-btn[data-active-layer="classic"] {
            background-color: #2f4538;
            background-image:
                url('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/14/5525/8890'),
                url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 80 80'%3E%3Crect width='80' height='80' fill='%23293f32'/%3E%3Cpath d='M0 18 L45 0 L80 28 L80 80 L18 80 L0 52 Z' fill='%233b5642'/%3E%3Cpath d='M12 10 Q42 35 72 14 T80 65 L40 80 L5 58 Z' fill='%234d684c' opacity='0.85'/%3E%3Cpath d='M0 62 Q32 48 80 56' stroke='%239aa599' stroke-width='2.5' fill='none' opacity='0.75'/%3E%3C/svg%3E");
        }

        /* Zvolená letecká mapa -> tlačítko ukazuje náhled klasické mapy */
        .layer-toggle-btn[data-active-layer="aerial"] {
            background-color: #f1efe9;
            background-image:
                url('https://tile.openstreetmap.org/14/8890/5525.png'),
                url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 80 80'%3E%3Crect width='80' height='80' fill='%23f2efe9'/%3E%3Cpath d='M0 0 H34 V32 H0 Z' fill='%23cdebb0'/%3E%3Cpath d='M52 46 H80 V80 H52 Z' fill='%23cdebb0'/%3E%3Cpath d='M0 36 L80 24 M38 0 L48 80 M0 64 L80 58' stroke='%23ffffff' stroke-width='5' fill='none'/%3E%3Cpath d='M0 36 L80 24 M38 0 L48 80' stroke='%23f9b233' stroke-width='2.5' fill='none'/%3E%3C/svg%3E");
        }

        /* Původní ikona vrstev uprostřed se jemným světlým podkladem pro čitelnost */
        .layer-toggle-icon {
            display: block;
            width: calc(var(--layer-btn-size) * 0.56);
            height: calc(var(--layer-btn-size) * 0.56);
            border-radius: 0.3rem;
            background-color: rgba(255, 255, 255, 0.86);
            background-image: url('https://unpkg.com/leaflet@1.9.4/dist/images/layers.png');
            background-repeat: no-repeat;
            background-position: center;
            background-size: 76% 76%;
            box-shadow: 0 1px 4px rgba(15, 23, 42, 0.28);
            pointer-events: none;
        }

        /* Vpravo dole: měřítko nalevo vedle tlačítka - zarovnané ze spodu */
        .leaflet-bottom.leaflet-right {
            display: grid !important;
            grid-template-columns: auto auto;
            grid-template-rows: auto auto;
            align-items: end;
            justify-items: end;
            column-gap: var(--ctrl-gap);
            row-gap: 0.25rem;
            padding-bottom: calc(var(--ctrl-gap) + env(safe-area-inset-bottom, 0rem));
            padding-right: calc(var(--ctrl-gap) + env(safe-area-inset-right, 0rem));
        }

        .leaflet-bottom.leaflet-right .leaflet-control-scale {
            grid-column: 1;
            grid-row: 1;
            align-self: end;
        }

        .leaflet-control-scale-line {
            margin: 0 !important;
            font-size: clamp(0.72rem, 0.8vw, 0.85rem) !important;
            color: #0f172a;
            border-color: #0f172a;
            background: rgba(255, 255, 255, 0.88);
        }

        .leaflet-bottom.leaflet-right .leaflet-control-zoom {
            grid-column: 2;
            grid-row: 1;
            align-self: end;
            border: 2px solid rgba(0, 0, 0, 0.2) !important;
            background-clip: padding-box;
            border-radius: 0.35rem;
            box-shadow: 0 0.1rem 0.35rem rgba(15, 23, 42, 0.15);
            overflow: hidden;
        }

        .leaflet-bottom.leaflet-right .leaflet-control-attribution {
            grid-column: 1 / -1;
            grid-row: 2;
            justify-self: end;
        }

        .leaflet-control-zoom a {
            display: flex !important;
            align-items: center;
            justify-content: center;
            width: var(--ctrl-size) !important;
            height: var(--ctrl-size) !important;
            line-height: 1 !important;
            font-size: calc(var(--ctrl-size) * 0.56) !important;
        }

        @media (pointer: coarse) {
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

        /* Pravý detailní panel (končí nad tlačítky + a - vpravo dole) */
        #parcel-panel {
            position: fixed;
            top: calc(var(--ctrl-gap) + env(safe-area-inset-top, 0rem));
            right: calc(var(--ctrl-gap) + env(safe-area-inset-right, 0rem));
            width: clamp(15rem, 26vw, 22rem);
            max-width: calc(100vw - 2 * var(--ctrl-gap));
            max-height: calc(100dvh - 2 * var(--ctrl-size) - 4.2rem - env(safe-area-inset-top, 0rem) - env(safe-area-inset-bottom, 0rem));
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
                max-height: 50dvh;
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