<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../src/Database.php';

function normalizeSearchText(string $text): string
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    $text = strtr($text, [
        'á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e',
        'í' => 'i', 'ň' => 'n', 'ó' => 'o', 'ř' => 'r', 'š' => 's',
        'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z',
        'ĺ' => 'l', 'ľ' => 'l', 'ŕ' => 'r', 'ô' => 'o', 'ä' => 'a',
        '.' => ' ', ',' => ' ',
    ]);
    return preg_replace('/\s+/', ' ', $text) ?? $text;
}

function formatParcelProperties(array $row): array
{
    return [
        'ruian_id'       => (int) $row['ruian_id'],
        'parcelni_cislo' => $row['parcelni_cislo'],
        'ku_kod'         => (int) $row['ku_kod'],
        'ku_nazev'       => $row['ku_nazev'],
        'vymera'         => $row['vymera'] !== null ? (int) $row['vymera'] : null,
        'druh_pozemku'   => $row['druh_pozemku'],
        'zpusob_vyuziti' => $row['zpusob_vyuziti'],
        'zpusob_ochrany' => $row['zpusob_ochrany'],
        'bpej'           => $row['bpej'],
        'plati_od'       => $row['plati_od'],
        'budovy'         => $row['budovy_json'] !== null
            ? json_decode($row['budovy_json'], true, 512, JSON_THROW_ON_ERROR)
            : [],
    ];
}

try {
    $pdo = Database::connect();

    // 1. Našeptávač adres i parcelních čísel (?q=...)
    if (isset($_GET['q'])) {
        $rawQ = trim((string) $_GET['q']);
        $normQ = normalizeSearchText($rawQ);
        if ($normQ === '') {
            echo json_encode(['results' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $parcelResults = [];

        // Rozpoznání dotazu začínajícího parcelním číslem (např. "2129", "1852/2", "st. 45", "2129 Jičín")
        if (preg_match('/^(st\.?\s*\d+(?:\/\d+)?|\d+(?:\/\d+)?)(?:\s+(.+))?$/iu', $rawQ, $matches)) {
            $compactParcel = preg_replace('/[\s.]+/u', '', mb_strtolower($matches[1], 'UTF-8')) ?? '';
            $kuFilterNorm = isset($matches[2]) ? normalizeSearchText($matches[2]) : '';

            // Pokud uživatel nenapsal "st", hledáme pozemkové (2129) i stavební (st. 2129) parcely
            $hasStPrefix = str_starts_with($compactParcel, 'st');
            $exactMain = $compactParcel;
            $exactSt   = $hasStPrefix ? $compactParcel : ('st' . $compactParcel);

            $stmtParcels = $pdo->prepare("
                SELECT ruian_id, parcelni_cislo, ku_kod, ku_nazev,
                       vymera, druh_pozemku, zpusob_vyuziti,
                       zpusob_ochrany, bpej, plati_od, budovy_json,
                       (min_lat + max_lat) / 2.0 AS lat,
                       (min_lng + max_lng) / 2.0 AS lng
                FROM parcely
                WHERE REPLACE(REPLACE(LOWER(parcelni_cislo), ' ', ''), '.', '') LIKE :prefix_main
                   OR REPLACE(REPLACE(LOWER(parcelni_cislo), ' ', ''), '.', '') LIKE :prefix_st
                ORDER BY
                    CASE
                        WHEN REPLACE(REPLACE(LOWER(parcelni_cislo), ' ', ''), '.', '') IN (:exact_main, :exact_st) THEN 0
                        WHEN REPLACE(REPLACE(LOWER(parcelni_cislo), ' ', ''), '.', '') LIKE :sub_main
                          OR REPLACE(REPLACE(LOWER(parcelni_cislo), ' ', ''), '.', '') LIKE :sub_st THEN 1
                        ELSE 2
                    END,
                    LENGTH(REPLACE(REPLACE(LOWER(parcelni_cislo), ' ', ''), '.', '')) ASC,
                    CASE WHEN LOWER(parcelni_cislo) LIKE 'st.%' THEN 1 ELSE 0 END ASC,
                    parcelni_cislo ASC,
                    ku_nazev ASC
                LIMIT 200
            ");
            $stmtParcels->execute([
                ':prefix_main' => $exactMain . '%',
                ':prefix_st'   => $exactSt . '%',
                ':exact_main'  => $exactMain,
                ':exact_st'    => $exactSt,
                ':sub_main'    => $exactMain . '/%',
                ':sub_st'      => $exactSt . '/%',
            ]);

            while ($row = $stmtParcels->fetch()) {
                if ($kuFilterNorm !== '' && !str_contains(normalizeSearchText((string) $row['ku_nazev']), $kuFilterNorm)) {
                    continue;
                }

                $isBuildingParcel = str_starts_with(mb_strtolower((string) $row['parcelni_cislo'], 'UTF-8'), 'st.');
                $labelPrefix = $isBuildingParcel ? 'Stavební parcela ' : 'Parcela ';

                $subtitleParts = array_filter([
                    $row['ku_nazev'] ?? null,
                    $row['druh_pozemku'] ?? null,
                    $row['vymera'] !== null ? number_format((int) $row['vymera'], 0, ',', ' ') . ' m²' : null,
                ]);

                $parcelResults[] = [
                    'type'     => 'parcel',
                    'id'       => (int) $row['ruian_id'],
                    'adresa'   => $labelPrefix . $row['parcelni_cislo'] . ' – ' . $row['ku_nazev'],
                    'title'    => $labelPrefix . $row['parcelni_cislo'],
                    'subtitle' => implode(' • ', $subtitleParts),
                    'lat'      => (float) $row['lat'],
                    'lng'      => (float) $row['lng'],
                    'parcel'   => formatParcelProperties($row),
                ];

                if (count($parcelResults) >= 15) {
                    break;
                }
            }
        }

        // Vyhledávání podle adresy
        $stmt = $pdo->prepare("
            SELECT a.id, a.adresa, a.lat, a.lng,
                   p.ruian_id, p.parcelni_cislo, p.ku_kod, p.ku_nazev,
                   p.vymera, p.druh_pozemku, p.zpusob_vyuziti,
                   p.zpusob_ochrany, p.bpej, p.plati_od, p.budovy_json
            FROM adresy a
            JOIN parcely p ON p.ruian_id = a.parcela_ruian_id
            WHERE a.adresa_norm LIKE :contains
            ORDER BY CASE WHEN a.adresa_norm LIKE :prefix THEN 0 ELSE 1 END, a.id ASC
            LIMIT 30
        ");
        $stmt->execute([
            ':contains' => '%' . $normQ . '%',
            ':prefix'   => $normQ . '%',
        ]);

        $addressResults = [];
        while ($row = $stmt->fetch()) {
            $addressResults[] = [
                'type'   => 'address',
                'id'     => (int) $row['id'],
                'adresa' => $row['adresa'],
                'lat'    => (float) $row['lat'],
                'lng'    => (float) $row['lng'],
                'parcel' => formatParcelProperties($row),
            ];
        }

        $results = array_slice(array_merge($parcelResults, $addressResults), 0, 40);

        echo json_encode(['results' => $results], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    // 2. Přehled katastrálních území pro oddálený pohled
    if (($_GET['type'] ?? '') === 'ku') {
        $stmt = $pdo->query("SELECT ku_nazev, pocet_parcel, geometry FROM katastralni_uzemi ORDER BY ku_nazev");
        $features = [];

        while ($row = $stmt->fetch()) {
            $features[] = [
                'type' => 'Feature',
                'id' => $row['ku_nazev'],
                'properties' => [
                    'ku_nazev'     => $row['ku_nazev'],
                    'pocet_parcel' => (int) $row['pocet_parcel'],
                ],
                'geometry' => json_decode($row['geometry'], true, 512, JSON_THROW_ON_ERROR),
            ];
        }

        echo json_encode([
            'type' => 'FeatureCollection',
            'count' => count($features),
            'features' => $features,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    // 3. Detailní parcely v aktuálním výřezu obrazovky
    $minLat = isset($_GET['minLat']) ? (float) $_GET['minLat'] : 50.4360;
    $maxLat = isset($_GET['maxLat']) ? (float) $_GET['maxLat'] : 50.4385;
    $minLng = isset($_GET['minLng']) ? (float) $_GET['minLng'] : 15.3500;
    $maxLng = isset($_GET['maxLng']) ? (float) $_GET['maxLng'] : 15.3540;

    if ($minLat >= $maxLat || $minLng >= $maxLng) {
        http_response_code(400);
        echo json_encode(['error' => 'Neplatne souradnice vyrezu.']);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT ruian_id, parcelni_cislo, ku_kod, ku_nazev, vymera, druh_pozemku,
               zpusob_vyuziti, zpusob_ochrany, bpej, plati_od, budovy_json, geometry
        FROM parcely
        WHERE max_lat >= :minLat
          AND min_lat <= :maxLat
          AND max_lng >= :minLng
          AND min_lng <= :maxLng
        LIMIT 15000
    ");
    $stmt->execute([
        ':minLat' => $minLat,
        ':maxLat' => $maxLat,
        ':minLng' => $minLng,
        ':maxLng' => $maxLng,
    ]);

    $features = [];
    while ($row = $stmt->fetch()) {
        $features[] = [
            'type' => 'Feature',
            'id' => (int) $row['ruian_id'],
            'properties' => formatParcelProperties($row),
            'geometry' => json_decode($row['geometry'], true, 512, JSON_THROW_ON_ERROR),
        ];
    }

    echo json_encode([
        'type' => 'FeatureCollection',
        'count' => count($features),
        'features' => $features,
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Chyba serveru: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}