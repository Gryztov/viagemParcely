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

/**
 * Sestaví SQL podmínku pro aktivní filtr (druhy pozemků + výměra od/do).
 *
 * @param string[] $druhy
 * @return array{0: string, 1: array<int, string|int>}
 */
function buildFilterSqlClause(string $alias, array $druhy, ?int $minVymera, ?int $maxVymera): array
{
    $conditions = [];
    $params = [];

    if (!empty($druhy)) {
        $placeholders = implode(', ', array_fill(0, count($druhy), '?'));
        $conditions[] = "TRIM({$alias}.druh_pozemku) IN ({$placeholders})";
        foreach ($druhy as $d) {
            $params[] = $d;
        }
    }

    if ($minVymera !== null && $minVymera > 0) {
        $conditions[] = "{$alias}.vymera IS NOT NULL AND {$alias}.vymera >= ?";
        $params[] = $minVymera;
    }

    if ($maxVymera !== null) {
        $conditions[] = "{$alias}.vymera IS NOT NULL AND {$alias}.vymera <= ?";
        $params[] = $maxVymera;
    }

    if (empty($conditions)) {
        return ['', []];
    }

    return [' AND ' . implode(' AND ', $conditions), $params];
}

try {
    $pdo = Database::connect();

    // 0. Metadata pro filtr (dostupné druhy pozemků v databázi + počty)
    if (($_GET['type'] ?? '') === 'meta') {
        $stmtTypes = $pdo->query("
            SELECT TRIM(druh_pozemku) AS nazev, COUNT(*) AS pocet
            FROM parcely
            WHERE druh_pozemku IS NOT NULL AND TRIM(druh_pozemku) <> ''
            GROUP BY TRIM(druh_pozemku)
            ORDER BY pocet DESC, nazev ASC
        ");

        $druhyPozemku = [];
        while ($row = $stmtTypes->fetch()) {
            $druhyPozemku[] = [
                'nazev' => (string) $row['nazev'],
                'pocet' => (int) $row['pocet'],
            ];
        }

        echo json_encode([
            'druhy_pozemku' => $druhyPozemku,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    // 1. Našeptávač adres i parcelních čísel (?q=...) s volitelným respektováním filtru
    if (isset($_GET['q'])) {
        $rawQ = trim((string) $_GET['q']);
        $normQ = normalizeSearchText($rawQ);
        if ($normQ === '') {
            echo json_encode(['results' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $filterDruhy = [];
        if (isset($_GET['druhy']) && is_array($_GET['druhy'])) {
            foreach ($_GET['druhy'] as $d) {
                $trimmed = trim((string) $d);
                if ($trimmed !== '') {
                    $filterDruhy[] = $trimmed;
                }
            }
        }

        $minVymera = (isset($_GET['minVymera']) && $_GET['minVymera'] !== '' && is_numeric($_GET['minVymera']))
            ? max(0, (int) $_GET['minVymera'])
            : null;
        $maxVymera = (isset($_GET['maxVymera']) && $_GET['maxVymera'] !== '' && is_numeric($_GET['maxVymera']))
            ? max(0, (int) $_GET['maxVymera'])
            : null;

        [$filterClause, $filterParams] = buildFilterSqlClause('p', $filterDruhy, $minVymera, $maxVymera);

        $parcelResults = [];

        // Rozpoznání dotazu začínajícího parcelním číslem (např. "2129", "1852/2", "st. 45", "2129 Jičín")
        if (preg_match('/^(st\.?\s*\d+(?:\/\d+)?|\d+(?:\/\d+)?)(?:\s+(.+))?$/iu', $rawQ, $matches)) {
            $compactParcel = preg_replace('/[\s.]+/u', '', mb_strtolower($matches[1], 'UTF-8')) ?? '';
            $kuFilterNorm = isset($matches[2]) ? normalizeSearchText($matches[2]) : '';

            $hasStPrefix = str_starts_with($compactParcel, 'st');
            $exactMain = $compactParcel;
            $exactSt   = $hasStPrefix ? $compactParcel : ('st' . $compactParcel);

            $sqlParcels = "
                SELECT p.ruian_id, p.parcelni_cislo, p.ku_kod, p.ku_nazev,
                       p.vymera, p.druh_pozemku, p.zpusob_vyuziti,
                       p.zpusob_ochrany, p.bpej, p.plati_od, p.budovy_json,
                       (p.min_lat + p.max_lat) / 2.0 AS lat,
                       (p.min_lng + p.max_lng) / 2.0 AS lng
                FROM parcely p
                WHERE (
                    REPLACE(REPLACE(LOWER(p.parcelni_cislo), ' ', ''), '.', '') LIKE ?
                    OR REPLACE(REPLACE(LOWER(p.parcelni_cislo), ' ', ''), '.', '') LIKE ?
                )
                {$filterClause}
                ORDER BY
                    CASE
                        WHEN REPLACE(REPLACE(LOWER(p.parcelni_cislo), ' ', ''), '.', '') IN (?, ?) THEN 0
                        WHEN REPLACE(REPLACE(LOWER(p.parcelni_cislo), ' ', ''), '.', '') LIKE ?
                          OR REPLACE(REPLACE(LOWER(p.parcelni_cislo), ' ', ''), '.', '') LIKE ? THEN 1
                        ELSE 2
                    END,
                    LENGTH(REPLACE(REPLACE(LOWER(p.parcelni_cislo), ' ', ''), '.', '')) ASC,
                    CASE WHEN LOWER(p.parcelni_cislo) LIKE 'st.%' THEN 1 ELSE 0 END ASC,
                    p.parcelni_cislo ASC,
                    p.ku_nazev ASC
                LIMIT 200
            ";

            $parcelExecParams = array_merge(
                [$exactMain . '%', $exactSt . '%'],
                $filterParams,
                [$exactMain, $exactSt, $exactMain . '/%', $exactSt . '/%']
            );

            $stmtParcels = $pdo->prepare($sqlParcels);
            $stmtParcels->execute($parcelExecParams);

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

        // Vyhledávání podle adresy (s respektováním aktivního filtru)
        $sqlAddr = "
            SELECT a.id, a.adresa, a.lat, a.lng,
                   p.ruian_id, p.parcelni_cislo, p.ku_kod, p.ku_nazev,
                   p.vymera, p.druh_pozemku, p.zpusob_vyuziti,
                   p.zpusob_ochrany, p.bpej, p.plati_od, p.budovy_json
            FROM adresy a
            JOIN parcely p ON p.ruian_id = a.parcela_ruian_id
            WHERE a.adresa_norm LIKE ?
            {$filterClause}
            ORDER BY CASE WHEN a.adresa_norm LIKE ? THEN 0 ELSE 1 END, a.id ASC
            LIMIT 30
        ";

        $addrExecParams = array_merge(
            ['%' . $normQ . '%'],
            $filterParams,
            [$normQ . '%']
        );

        $stmt = $pdo->prepare($sqlAddr);
        $stmt->execute($addrExecParams);

        $addressResults = [];
        while ($row = $stmt->fetch()) {
            $subtitleParts = array_filter([
                $row['druh_pozemku'] ?? null,
                $row['vymera'] !== null ? number_format((int) $row['vymera'], 0, ',', ' ') . ' m²' : null,
            ]);

            $addressResults[] = [
                'type'     => 'address',
                'id'       => (int) $row['id'],
                'adresa'   => $row['adresa'],
                'title'    => $row['adresa'],
                'subtitle' => implode(' • ', $subtitleParts),
                'lat'      => (float) $row['lat'],
                'lng'      => (float) $row['lng'],
                'parcel'   => formatParcelProperties($row),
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