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

    // 1. Našeptávač adres (?q=...)
    if (isset($_GET['q'])) {
        $normQ = normalizeSearchText((string) $_GET['q']);
        if ($normQ === '') {
            echo json_encode(['results' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT a.id, a.adresa, a.lat, a.lng,
                   p.ruian_id, p.parcelni_cislo, p.ku_kod, p.ku_nazev,
                   p.vymera, p.druh_pozemku, p.zpusob_vyuziti,
                   p.zpusob_ochrany, p.bpej, p.plati_od, p.budovy_json
            FROM adresy a
            JOIN parcely p ON p.ruian_id = a.parcela_ruian_id
            WHERE a.adresa_norm LIKE :contains
            ORDER BY CASE WHEN a.adresa_norm LIKE :prefix THEN 0 ELSE 1 END, a.id ASC
            LIMIT 40
        ");
        $stmt->execute([
            ':contains' => '%' . $normQ . '%',
            ':prefix'   => $normQ . '%',
        ]);

        $results = [];
        while ($row = $stmt->fetch()) {
            $results[] = [
                'id'     => (int) $row['id'],
                'adresa' => $row['adresa'],
                'lat'    => (float) $row['lat'],
                'lng'    => (float) $row['lng'],
                'parcel' => formatParcelProperties($row),
            ];
        }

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