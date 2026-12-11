<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Mapa parcel – Jičín</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%232093D5'/%3E%3Cg fill='none' stroke='%23FFFFFF' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolygon points='6 10.5 6 24 12.5 20.5 19.5 24 26 20.5 26 7 19.5 10.5 12.5 7 6 10.5'/%3E%3Cline x1='12.5' y1='7' x2='12.5' y2='20.5'/%3E%3Cline x1='19.5' y1='10.5' x2='19.5' y2='24'/%3E%3C/g%3E%3C/svg%3E">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Red+Hat+Display:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        :root {
            --brand-primary: #2093D5;
            --brand-primary-dark: #187ab3;
            --brand-primary-soft: #eef7fd;
            --brand-primary-border: #bfe3f7;
            --brand-white: #FFFFFF;
            --text-dark: #1e293b;
            --text-muted: #64748b;
            --border-subtle: #e2e8f0;
            --font-brand: 'Red Hat Display', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;

            --ctrl-size: clamp(2.1rem, 2.6vw, 2.45rem);
            --layer-btn-size: clamp(2.95rem, 3.7vw, 3.5rem);
            --ctrl-gap: clamp(0.5rem, 0.85vw, 0.7rem);
        }

        @media (pointer: coarse) {
            :root {
                --ctrl-size: 2.65rem;
                --layer-btn-size: 3.55rem;
                --ctrl-gap: 0.6rem;
            }
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            -webkit-tap-highlight-color: transparent;
        }

        html {
            font-size: clamp(0.82rem, 0.75vw + 0.45dvh, 1.05rem);
            touch-action: manipulation;
        }

        html, body, .leaflet-container {
            width: 100vw;
            height: 100dvh;
            overflow: hidden;
            overscroll-behavior: none;
            font-family: var(--font-brand) !important;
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

        /* Vlevo nahoře: vyhledávání + čtvercové tlačítko filtru vedle sebe */
        .top-left-bar {
            display: flex;
            align-items: center;
            gap: var(--ctrl-gap);
            max-width: calc(100vw - 2 * var(--ctrl-gap) - env(safe-area-inset-left, 0rem) - env(safe-area-inset-right, 0rem));
            z-index: 1050;
        }

        .address-search-control {
            position: relative;
            flex: 1 1 auto;
            width: clamp(13.5rem, 29vw, 24.5rem);
            min-width: 0;
            z-index: 1060;
        }

        .address-search-box {
            display: flex;
            align-items: center;
            width: 100%;
            height: calc(var(--ctrl-size) + 4px);
            background: var(--brand-white) !important;
            border: 1.5px solid var(--border-subtle);
            border-radius: 0.65rem;
            box-shadow: 0 0.25rem 0.9rem rgba(15, 23, 42, 0.1);
            padding: 0 0.5rem 0 0.75rem;
            gap: 0.45rem;
            transition: border-color 0.16s ease, box-shadow 0.16s ease;
        }

        .address-search-box:focus-within {
            border-color: var(--brand-primary);
            box-shadow: 0 0 0 3px rgba(32, 147, 213, 0.18), 0 0.3rem 1rem rgba(15, 23, 42, 0.12);
        }

        .address-search-icon {
            flex-shrink: 0;
            width: 1.05rem;
            height: 1.05rem;
            color: var(--brand-primary);
            pointer-events: none;
        }

        .address-search-input {
            flex: 1 1 auto;
            min-width: 0;
            height: 100%;
            border: none !important;
            outline: none !important;
            background: transparent !important;
            color: var(--text-dark);
            font-family: var(--font-brand);
            font-weight: 500;
            font-size: clamp(0.8rem, 0.9vw, 0.94rem);
        }

        .address-search-input::placeholder {
            color: var(--text-muted);
            font-weight: 400;
            opacity: 1;
        }

        .address-search-clear {
            display: none;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            width: 1.5rem;
            height: 1.5rem;
            border: none;
            border-radius: 0.35rem;
            background: transparent;
            color: var(--text-muted);
            font-family: var(--font-brand);
            font-size: 1.15rem;
            font-weight: 600;
            line-height: 1;
            cursor: pointer;
            transition: background 0.14s ease, color 0.14s ease;
        }

        .address-search-clear.visible {
            display: inline-flex;
        }

        .address-search-clear:hover {
            background: var(--brand-primary-soft);
            color: var(--brand-primary);
        }

        .address-suggestions {
            display: none;
            position: absolute;
            top: calc(100% + 0.35rem);
            left: 0;
            right: 0;
            background: var(--brand-white);
            border: 1.5px solid var(--border-subtle);
            border-radius: 0.65rem;
            box-shadow: 0 0.7rem 1.8rem rgba(15, 23, 42, 0.16);
            max-height: calc(5 * 3.1rem + 2.2rem);
            overflow-y: auto;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            z-index: 1200;
        }

        .address-suggestions.open {
            display: block;
        }

        .address-filter-notice {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.42rem 0.8rem;
            background: var(--brand-primary-soft);
            border-bottom: 1px solid var(--brand-primary-border);
            font-size: 0.73rem;
            font-weight: 600;
            color: var(--brand-primary-dark);
        }

        .address-filter-bypass-btn {
            border: none;
            background: transparent;
            color: var(--brand-primary);
            font-family: var(--font-brand);
            font-size: 0.73rem;
            font-weight: 700;
            text-decoration: underline;
            cursor: pointer;
            flex-shrink: 0;
        }

        .address-suggestion-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.6rem;
            min-height: 2.75rem;
            padding: 0.48rem 0.8rem;
            font-size: clamp(0.78rem, 0.88vw, 0.92rem);
            font-weight: 500;
            color: var(--text-dark);
            border-bottom: thin solid #f1f5f9;
            cursor: pointer;
            line-height: 1.3;
            transition: background 0.12s ease, color 0.12s ease;
        }

        .address-suggestion-item:last-child {
            border-bottom: none;
        }

        .address-suggestion-item:hover,
        .address-suggestion-item.active {
            background: var(--brand-primary-soft);
            color: var(--brand-primary-dark);
        }

        .address-suggestion-main {
            display: flex;
            flex-direction: column;
            min-width: 0;
            flex: 1 1 auto;
        }

        .address-suggestion-title {
            font-weight: 600;
            color: inherit;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .address-suggestion-sub {
            font-size: 0.74rem;
            font-weight: 500;
            color: var(--text-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-top: 0.08rem;
        }

        .address-suggestion-badge {
            flex-shrink: 0;
            padding: 0.14rem 0.5rem;
            border-radius: 999px;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.02em;
            background: #f1f5f9;
            color: var(--text-muted);
        }

        .address-suggestion-badge.is-parcel {
            background: var(--brand-primary-soft);
            color: var(--brand-primary);
        }

        .address-suggestion-empty {
            padding: 0.65rem 0.8rem;
            font-size: clamp(0.78rem, 0.86vw, 0.9rem);
            color: var(--text-muted);
        }

        /* Čtvercové tlačítko filtru napravo od vyhledávání (stejná výška jako vyhledávání) */
        .parcel-filter-control {
            position: relative;
            flex: 0 0 calc(var(--ctrl-size) + 4px);
            z-index: 1065;
        }

        .parcel-filter-btn {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            width: calc(var(--ctrl-size) + 4px);
            height: calc(var(--ctrl-size) + 4px);
            background: var(--brand-white);
            color: var(--text-dark);
            border: 1.5px solid var(--border-subtle);
            border-radius: 0.65rem;
            box-shadow: 0 0.25rem 0.9rem rgba(15, 23, 42, 0.1);
            cursor: pointer;
            transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .parcel-filter-btn:hover {
            background: var(--brand-primary-soft);
            color: var(--brand-primary);
            border-color: var(--brand-primary-border);
        }

        .parcel-filter-btn.is-open {
            border-color: var(--brand-primary);
            color: var(--brand-primary);
            box-shadow: 0 0 0 3px rgba(32, 147, 213, 0.18), 0 0.3rem 1rem rgba(15, 23, 42, 0.12);
        }

        .parcel-filter-btn.has-active {
            background: var(--brand-primary);
            color: var(--brand-white);
            border-color: var(--brand-primary);
        }

        .parcel-filter-btn.has-active:hover {
            background: var(--brand-primary-dark);
            color: var(--brand-white);
        }

        .filter-active-badge {
            display: none;
            position: absolute;
            top: -0.35rem;
            right: -0.35rem;
            min-width: 1.15rem;
            height: 1.15rem;
            padding: 0 0.28rem;
            border-radius: 999px;
            background: #0f172a;
            color: var(--brand-white);
            border: 2px solid var(--brand-white);
            font-size: 0.65rem;
            font-weight: 800;
            line-height: 1;
            align-items: center;
            justify-content: center;
        }

        .filter-active-badge.visible {
            display: inline-flex;
        }

        /* Rozbalovací panel filtru (otevírá se doprava na desktopu, zarovnaně pod lištou na užších displejích) */
        .parcel-filter-popover {
            display: none;
            position: absolute;
            top: calc(100% + 0.42rem);
            left: 0;
            width: 22.5rem;
            max-width: calc(100vw - 2 * var(--ctrl-gap) - env(safe-area-inset-left, 0rem) - env(safe-area-inset-right, 0rem));
            max-height: calc(100dvh - var(--ctrl-size) - 2.6rem - env(safe-area-inset-top, 0rem) - env(safe-area-inset-bottom, 0rem));
            flex-direction: column;
            background: var(--brand-white);
            color: var(--text-dark);
            border: 1.5px solid var(--border-subtle);
            border-radius: 0.85rem;
            box-shadow: 0 0.85rem 2.2rem rgba(15, 23, 42, 0.18);
            overflow: hidden;
            z-index: 1250;
        }

        .parcel-filter-popover.open {
            display: flex;
        }

        @media (max-width: 66rem) {
            .top-left-bar {
                width: calc(100vw - 2 * var(--ctrl-gap) - env(safe-area-inset-left, 0rem) - env(safe-area-inset-right, 0rem));
            }

            .parcel-filter-popover {
                left: auto;
                right: 0;
                width: min(22.5rem, calc(100vw - 2 * var(--ctrl-gap) - env(safe-area-inset-left, 0rem) - env(safe-area-inset-right, 0rem)));
            }
        }

        @media (max-width: 44rem) {
            .parcel-filter-popover {
                position: fixed;
                top: calc(var(--ctrl-gap) + var(--ctrl-size) + 4px + 0.42rem + env(safe-area-inset-top, 0rem));
                left: 50%;
                right: auto;
                transform: translateX(-50%);
                width: min(22.5rem, calc(100vw - 2 * var(--ctrl-gap) - env(safe-area-inset-left, 0rem) - env(safe-area-inset-right, 0rem)));
            }
        }

        .filter-popover-header {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.72rem 0.95rem;
            background: var(--brand-primary);
            color: var(--brand-white);
        }

        .filter-popover-title {
            font-size: 0.92rem;
            font-weight: 700;
            letter-spacing: 0.01em;
        }

        .filter-popover-close {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 1.8rem;
            height: 1.8rem;
            border: none;
            border-radius: 0.4rem;
            background: rgba(255, 255, 255, 0.16);
            color: var(--brand-white);
            font-family: var(--font-brand);
            font-size: 1.2rem;
            font-weight: 600;
            line-height: 1;
            cursor: pointer;
            transition: background 0.14s ease;
        }

        .filter-popover-close:hover {
            background: rgba(255, 255, 255, 0.28);
        }

        .filter-popover-body {
            flex: 1 1 auto;
            overflow-y: auto;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            padding: 0.85rem 0.95rem;
            display: flex;
            flex-direction: column;
            gap: 0.95rem;
        }

        .filter-section {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .filter-section-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
        }

        .filter-section-label {
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-muted);
        }

        .filter-area-summary {
            font-size: 0.76rem;
            font-weight: 700;
            color: var(--brand-primary);
        }

        /* Zaškrtávací seznam druhů pozemků */
        .filter-checkbox-list {
            display: flex;
            flex-direction: column;
            gap: 0.3rem;
            max-height: 12.5rem;
            overflow-y: auto;
            overscroll-behavior: contain;
            padding-right: 0.2rem;
        }

        .filter-checkbox-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.38rem 0.55rem;
            border-radius: 0.48rem;
            border: 1px solid transparent;
            cursor: pointer;
            user-select: none;
            transition: background 0.12s ease, border-color 0.12s ease;
        }

        .filter-checkbox-item:hover {
            background: #f8fafc;
        }

        .filter-checkbox-item.is-checked {
            background: var(--brand-primary-soft);
            border-color: var(--brand-primary-border);
        }

        .filter-checkbox-left {
            display: flex;
            align-items: center;
            gap: 0.52rem;
            min-width: 0;
        }

        .filter-checkbox-item input[type="checkbox"] {
            width: 1rem;
            height: 1rem;
            accent-color: var(--brand-primary);
            cursor: pointer;
            flex-shrink: 0;
        }

        .filter-checkbox-name {
            font-size: 0.84rem;
            font-weight: 600;
            color: var(--text-dark);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .filter-checkbox-count {
            flex-shrink: 0;
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--text-muted);
            background: #f1f5f9;
            padding: 0.1rem 0.45rem;
            border-radius: 999px;
        }

        .filter-checkbox-item.is-checked .filter-checkbox-count {
            background: var(--brand-white);
            color: var(--brand-primary);
        }

        /* Dvojitý slider pro výměru Od – Do */
        .dual-range-wrap {
            position: relative;
            height: 1.75rem;
            display: flex;
            align-items: center;
            margin: 0.15rem 0.1rem;
        }

        .dual-range-track {
            position: absolute;
            left: 0;
            right: 0;
            height: 0.34rem;
            border-radius: 999px;
            background: #e2e8f0;
        }

        .dual-range-fill {
            position: absolute;
            height: 0.34rem;
            border-radius: 999px;
            background: var(--brand-primary);
            left: 0%;
            right: 0%;
        }

        .dual-range-input {
            position: absolute;
            left: 0;
            width: 100%;
            height: 1.75rem;
            margin: 0;
            background: transparent;
            pointer-events: none;
            -webkit-appearance: none;
            appearance: none;
        }

        .dual-range-input::-webkit-slider-thumb {
            pointer-events: auto;
            -webkit-appearance: none;
            appearance: none;
            width: 1.15rem;
            height: 1.15rem;
            border-radius: 50%;
            background: var(--brand-white);
            border: 2.5px solid var(--brand-primary);
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.24);
            cursor: grab;
            transition: transform 0.12s ease, background 0.12s ease;
        }

        .dual-range-input::-webkit-slider-thumb:hover,
        .dual-range-input::-webkit-slider-thumb:active {
            transform: scale(1.14);
            background: var(--brand-primary);
            cursor: grabbing;
        }

        .dual-range-input::-moz-range-thumb {
            pointer-events: auto;
            width: 1.15rem;
            height: 1.15rem;
            border-radius: 50%;
            background: var(--brand-white);
            border: 2.5px solid var(--brand-primary);
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.24);
            cursor: grab;
            transition: transform 0.12s ease, background 0.12s ease;
        }

        .dual-range-input::-moz-range-thumb:hover,
        .dual-range-input::-moz-range-thumb:active {
            transform: scale(1.14);
            background: var(--brand-primary);
            cursor: grabbing;
        }

        /* Přesná textová pole výměry Od – Do */
        .area-inputs-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.55rem;
        }

        .area-input-field {
            display: flex;
            flex-direction: column;
            gap: 0.22rem;
        }

        .area-input-field label {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--text-muted);
        }

        .area-input-box {
            display: flex;
            align-items: center;
            height: 2.2rem;
            padding: 0 0.55rem;
            border: 1.5px solid var(--border-subtle);
            border-radius: 0.5rem;
            background: var(--brand-white);
            transition: border-color 0.14s ease, box-shadow 0.14s ease;
        }

        .area-input-box:focus-within {
            border-color: var(--brand-primary);
            box-shadow: 0 0 0 2.5px rgba(32, 147, 213, 0.16);
        }

        .area-input-box input {
            width: 100%;
            min-width: 0;
            border: none;
            outline: none;
            background: transparent;
            font-family: var(--font-brand);
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--text-dark);
        }

        .area-input-box input::placeholder {
            color: var(--text-muted);
            font-weight: 600;
        }

        .area-input-unit {
            flex-shrink: 0;
            font-size: 0.74rem;
            font-weight: 600;
            color: var(--text-muted);
            margin-left: 0.25rem;
        }

        /* Patička filtru s tlačítky Reset a Aplikovat */
        .filter-popover-footer {
            flex-shrink: 0;
            display: grid;
            grid-template-columns: 1fr 1.35fr;
            gap: 0.55rem;
            padding: 0.72rem 0.95rem;
            background: #f8fafc;
            border-top: 1px solid var(--border-subtle);
        }

        .filter-btn-reset {
            height: 2.3rem;
            border: 1.5px solid var(--border-subtle);
            border-radius: 0.55rem;
            background: var(--brand-white);
            color: var(--text-dark);
            font-family: var(--font-brand);
            font-size: 0.84rem;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.14s ease, border-color 0.14s ease, color 0.14s ease;
        }

        .filter-btn-reset:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
        }

        .filter-btn-apply {
            height: 2.3rem;
            border: none;
            border-radius: 0.55rem;
            background: var(--brand-primary);
            color: var(--brand-white);
            font-family: var(--font-brand);
            font-size: 0.84rem;
            font-weight: 700;
            box-shadow: 0 0.2rem 0.65rem rgba(32, 147, 213, 0.28);
            cursor: pointer;
            transition: background 0.14s ease, transform 0.12s ease;
        }

        .filter-btn-apply:hover {
            background: var(--brand-primary-dark);
        }

        .filter-btn-apply:active {
            transform: scale(0.98);
        }

        /* Vlevo dole: čtvercový přepínač mapy s náhledem opačné vrstvy */
        .layer-toggle-btn {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            width: var(--layer-btn-size);
            height: var(--layer-btn-size);
            border: 2px solid var(--brand-white);
            outline: 1.5px solid rgba(32, 147, 213, 0.45);
            border-radius: 0.65rem;
            box-shadow: 0 0.25rem 0.85rem rgba(15, 23, 42, 0.2);
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            cursor: pointer;
            overflow: hidden;
            transition: transform 0.15s ease, box-shadow 0.15s ease, outline-color 0.15s ease;
        }

        .layer-toggle-btn:hover {
            transform: scale(1.04);
            outline-color: var(--brand-primary);
            box-shadow: 0 0.35rem 1rem rgba(32, 147, 213, 0.28);
        }

        .layer-toggle-btn:active {
            transform: scale(0.97);
        }

        .layer-toggle-btn[data-active-layer="classic"] {
            background-color: #2f4538;
            background-image:
                url('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/14/5525/8890'),
                url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 80 80'%3E%3Crect width='80' height='80' fill='%23293f32'/%3E%3Cpath d='M0 18 L45 0 L80 28 L80 80 L18 80 L0 52 Z' fill='%233b5642'/%3E%3Cpath d='M12 10 Q42 35 72 14 T80 65 L40 80 L5 58 Z' fill='%234d684c' opacity='0.85'/%3E%3Cpath d='M0 62 Q32 48 80 56' stroke='%239aa599' stroke-width='2.5' fill='none' opacity='0.75'/%3E%3C/svg%3E");
        }

        .layer-toggle-btn[data-active-layer="aerial"] {
            background-color: #f1efe9;
            background-image:
                url('https://tile.openstreetmap.org/14/8890/5525.png'),
                url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 80 80'%3E%3Crect width='80' height='80' fill='%23f2efe9'/%3E%3Cpath d='M0 0 H34 V32 H0 Z' fill='%23cdebb0'/%3E%3Cpath d='M52 46 H80 V80 H52 Z' fill='%23cdebb0'/%3E%3Cpath d='M0 36 L80 24 M38 0 L48 80 M0 64 L80 58' stroke='%23ffffff' stroke-width='5' fill='none'/%3E%3Cpath d='M0 36 L80 24 M38 0 L48 80' stroke='%23f9b233' stroke-width='2.5' fill='none'/%3E%3C/svg%3E");
        }

        .layer-toggle-icon {
            display: block;
            width: calc(var(--layer-btn-size) * 0.56);
            height: calc(var(--layer-btn-size) * 0.56);
            border-radius: 0.4rem;
            background-color: rgba(255, 255, 255, 0.92);
            background-image: url('https://unpkg.com/leaflet@1.9.4/dist/images/layers.png');
            background-repeat: no-repeat;
            background-position: center;
            background-size: 74% 74%;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.25);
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
            row-gap: 0.3rem;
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
            font-family: var(--font-brand) !important;
            font-weight: 600;
            font-size: clamp(0.72rem, 0.8vw, 0.85rem) !important;
            color: var(--text-dark);
            border-color: var(--brand-primary);
            border-radius: 0 0 0.3rem 0.3rem;
            background: rgba(255, 255, 255, 0.92);
            box-shadow: 0 0.15rem 0.5rem rgba(15, 23, 42, 0.08);
        }

        .leaflet-bottom.leaflet-right .leaflet-control-zoom {
            grid-column: 2;
            grid-row: 1;
            align-self: end;
            border: 1.5px solid var(--border-subtle) !important;
            border-radius: 0.65rem;
            box-shadow: 0 0.25rem 0.9rem rgba(15, 23, 42, 0.12);
            overflow: hidden;
        }

        .leaflet-bottom.leaflet-right .leaflet-control-attribution {
            grid-column: 1 / -1;
            grid-row: 2;
            justify-self: end;
            font-family: var(--font-brand) !important;
            border-radius: 0.35rem 0 0 0;
            background: rgba(255, 255, 255, 0.82);
        }

        .leaflet-control-zoom a {
            display: flex !important;
            align-items: center;
            justify-content: center;
            width: var(--ctrl-size) !important;
            height: var(--ctrl-size) !important;
            line-height: 1 !important;
            font-family: var(--font-brand) !important;
            font-weight: 600;
            color: var(--text-dark) !important;
            font-size: calc(var(--ctrl-size) * 0.56) !important;
            transition: background 0.14s ease, color 0.14s ease;
        }

        .leaflet-control-zoom a:hover {
            background: var(--brand-primary-soft) !important;
            color: var(--brand-primary) !important;
        }

        /* Hover karta pro katastrální území */
        .leaflet-tooltip.ku-hover-tooltip {
            background: var(--brand-white);
            border: 1.5px solid var(--brand-primary-border);
            border-radius: 0.7rem;
            box-shadow: 0 0.5rem 1.4rem rgba(15, 23, 42, 0.16);
            padding: 0.55rem 0.8rem;
            color: var(--text-dark);
            font-family: var(--font-brand);
            pointer-events: none;
        }

        .leaflet-tooltip.ku-hover-tooltip::before {
            display: none;
        }

        .ku-tooltip-kicker {
            display: flex;
            align-items: center;
            gap: 0.32rem;
            font-size: 0.64rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--brand-primary);
            margin-bottom: 0.12rem;
        }

        .ku-tooltip-dot {
            width: 0.38rem;
            height: 0.38rem;
            border-radius: 50%;
            background: var(--brand-primary);
            flex-shrink: 0;
        }

        .ku-tooltip-name {
            font-size: 0.96rem;
            font-weight: 700;
            color: var(--text-dark);
            line-height: 1.25;
            margin-bottom: 0.35rem;
        }

        .ku-tooltip-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.16rem 0.55rem;
            border-radius: 999px;
            background: var(--brand-primary-soft);
            color: var(--brand-primary);
            font-size: 0.74rem;
            font-weight: 700;
            letter-spacing: 0.01em;
        }

        /* Plynulé zvýraznění parcely při zastavení kurzoru */
        .leaflet-overlay-pane svg path.parcel-hover-highlight {
            transition: fill-opacity 0.18s ease, stroke-opacity 0.18s ease;
            pointer-events: none;
        }

        @media (pointer: coarse) {
            .address-search-input {
                font-size: 0.94rem;
            }

            .address-suggestions {
                max-height: calc(5 * 3.3rem + 2.2rem);
            }

            .address-suggestion-item {
                min-height: 3.1rem;
                font-size: 0.9rem;
            }
        }

        /* Pravý detailní panel ve stylu Viagem (#2093D5 + #FFFFFF) */
        #parcel-panel {
            position: fixed;
            top: calc(var(--ctrl-gap) + env(safe-area-inset-top, 0rem));
            right: calc(var(--ctrl-gap) + env(safe-area-inset-right, 0rem));
            width: clamp(15.5rem, 26vw, 22.5rem);
            max-width: calc(100vw - 2 * var(--ctrl-gap));
            max-height: calc(100dvh - 2 * var(--ctrl-size) - 4.4rem - env(safe-area-inset-top, 0rem) - env(safe-area-inset-bottom, 0rem));
            display: flex;
            flex-direction: column;
            background: var(--brand-white);
            color: var(--text-dark);
            border-radius: 0.9rem;
            box-shadow: 0 0.8rem 2.2rem rgba(15, 23, 42, 0.18);
            border: 1.5px solid var(--border-subtle);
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
            gap: 0.6rem;
            padding: clamp(0.75rem, 1.5dvh, 1rem) clamp(0.9rem, 1.4vw, 1.15rem);
            background: var(--brand-primary);
            color: var(--brand-white);
        }

        .panel-header-brand {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            min-width: 0;
        }

        .panel-brand-mark {
            flex-shrink: 0;
            width: 1.65rem;
            height: 1.65rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.18);
            border-radius: 0.42rem;
            color: var(--brand-white);
        }

        .panel-header-titles {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .panel-brand-kicker {
            font-size: 0.62rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: rgba(255, 255, 255, 0.86);
            line-height: 1.1;
        }

        .panel-header h2 {
            font-size: clamp(0.95rem, 1.1vw, 1.12rem);
            font-weight: 700;
            letter-spacing: 0.01em;
            color: var(--brand-white);
            line-height: 1.25;
        }

        #close-panel-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 2.2rem;
            min-height: 2.2rem;
            background: rgba(255, 255, 255, 0.14);
            border: none;
            color: var(--brand-white);
            font-family: var(--font-brand);
            font-size: clamp(1.3rem, 1.6vw, 1.5rem);
            font-weight: 600;
            line-height: 1;
            cursor: pointer;
            border-radius: 0.45rem;
            transition: background 0.15s ease;
        }

        #close-panel-btn:hover,
        #close-panel-btn:active {
            background: rgba(255, 255, 255, 0.28);
        }

        .panel-body {
            flex: 1 1 auto;
            overflow-y: auto;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            padding: clamp(0.75rem, 1.5dvh, 1.05rem) clamp(0.9rem, 1.4vw, 1.15rem);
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
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-muted);
        }

        .info-value {
            font-size: clamp(0.88rem, 0.98vw, 1.04rem);
            font-weight: 600;
            color: var(--text-dark);
            word-break: break-word;
        }

        .info-value.highlight-badge {
            display: inline-flex;
            align-self: flex-start;
            padding: 0.18rem 0.6rem;
            border-radius: 999px;
            background: var(--brand-primary-soft);
            color: var(--brand-primary);
            font-weight: 700;
        }

        .building-section {
            margin-top: 0.15rem;
            padding: 0.7rem 0.8rem;
            background: var(--brand-primary-soft);
            border: 1px solid var(--brand-primary-border);
            border-radius: 0.65rem;
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .building-section.hidden {
            display: none;
        }

        .building-section-title {
            font-size: clamp(0.68rem, 0.78vw, 0.78rem);
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--brand-primary);
        }

        .building-card {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
            padding-top: 0.45rem;
            border-top: 1px solid var(--brand-primary-border);
        }

        .building-card:first-of-type {
            padding-top: 0;
            border-top: none;
        }

        .building-address {
            font-size: clamp(0.88rem, 0.98vw, 1rem);
            font-weight: 700;
            color: var(--text-dark);
        }

        .building-meta {
            font-size: clamp(0.76rem, 0.85vw, 0.88rem);
            font-weight: 500;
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
                border-radius: 1.15rem 1.15rem 0 0;
                border-left: none;
                border-right: none;
                border-bottom: none;
                box-shadow: 0 -0.5rem 1.6rem rgba(15, 23, 42, 0.22);
                transform: translateY(105%);
            }

            #parcel-panel.open {
                transform: translateY(0);
            }

            .panel-header {
                padding: 1.05rem 1rem 0.75rem 1rem;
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
                background: rgba(255, 255, 255, 0.45);
            }

            .panel-header h2 {
                font-size: 1.02rem;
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
                font-size: 0.94rem;
            }
        }
    </style>
</head>
<body>
    <div id="map"></div>

    <aside id="parcel-panel" aria-hidden="true">
        <div class="panel-header">
            <div class="panel-header-brand">
                <span class="panel-brand-mark" aria-hidden="true">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                        <polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"></polygon>
                        <line x1="8" y1="2" x2="8" y2="18"></line>
                        <line x1="16" y1="6" x2="16" y2="22"></line>
                    </svg>
                </span>
                <div class="panel-header-titles">
                    <span class="panel-brand-kicker">Mapa parcel</span>
                    <h2>Detail parcely</h2>
                </div>
            </div>
            <button id="close-panel-btn" type="button" title="Zavřít detail">&times;</button>
        </div>
        <div class="panel-body">
            <div class="info-row">
                <span class="info-label">Parcelní číslo</span>
                <span class="info-value highlight-badge" id="detail-parcelni-cislo">–</span>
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