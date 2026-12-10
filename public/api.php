<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../src/Database.php';

try {
    $pdo = Database::connect();
    $type = $_GET['type'] ?? 'parcely';

    // 1. Přehledové polygony všech katastrálních území podle ku_nazev
    if ($type === 'ku') {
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

    // 2. Všechny parcely jednoho kliknutého katastrálního území (ku_nazev)
    if (isset($_GET['ku_nazev']) && $_GET['ku_nazev'] !== '') {
        $stmt = $pdo->prepare("
            SELECT ruian_id, parcelni_cislo, ku_kod, ku_nazev, vymera, druh_pozemku, geometry
            FROM parcely
            WHERE ku_nazev = :ku_nazev
            LIMIT 15000
        ");
        $stmt->execute([':ku_nazev' => (string) $_GET['ku_nazev']]);
    } elseif (isset($_GET['minLat'], $_GET['maxLat'], $_GET['minLng'], $_GET['maxLng'])) {
        // 3. Všechny parcely v aktuálním výřezu obrazu (při vysokém zoomu > 16)
        $minLat = (float) $_GET['minLat'];
        $maxLat = (float) $_GET['maxLat'];
        $minLng = (float) $_GET['minLng'];
        $maxLng = (float) $_GET['maxLng'];

        if ($minLat >= $maxLat || $minLng >= $maxLng) {
            http_response_code(400);
            echo json_encode(['error' => 'Neplatne souradnice vyrezu.']);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT ruian_id, parcelni_cislo, ku_kod, ku_nazev, vymera, druh_pozemku, geometry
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
    } else {
        echo json_encode([
            'type' => 'FeatureCollection',
            'count' => 0,
            'features' => [],
        ]);
        exit;
    }

    $features = [];
    while ($row = $stmt->fetch()) {
        $features[] = [
            'type' => 'Feature',
            'id' => (int) $row['ruian_id'],
            'properties' => [
                'ruian_id'       => (int) $row['ruian_id'],
                'parcelni_cislo' => $row['parcelni_cislo'],
                'ku_kod'         => (int) $row['ku_kod'],
                'ku_nazev'       => $row['ku_nazev'],
                'vymera'         => $row['vymera'] !== null ? (int) $row['vymera'] : null,
                'druh_pozemku'   => $row['druh_pozemku'],
            ],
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