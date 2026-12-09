<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../src/Database.php';

try {
    $pdo = Database::connect();

    // Načtení hranic výřezu z URL (pokud chybí, použije se malý výřez centra Jičína)
    $minLat = isset($_GET['minLat']) ? (float) $_GET['minLat'] : 50.4360;
    $maxLat = isset($_GET['maxLat']) ? (float) $_GET['maxLat'] : 50.4385;
    $minLng = isset($_GET['minLng']) ? (float) $_GET['minLng'] : 15.3500;
    $maxLng = isset($_GET['maxLng']) ? (float) $_GET['maxLng'] : 15.3540;

    // Pojistka proti nesmyslným hodnotám
    if ($minLat >= $maxLat || $minLng >= $maxLng) {
        http_response_code(400);
        echo json_encode(['error' => 'Neplatne souradnice vyrezu.']);
        exit;
    }

    // Vybereme parcely, jejichž ohraničující obdélník se překrývá s obrazovkou
    // Zde se nastavuje limit zrovna načtených parcel kvůli plynulosti
    $stmt = $pdo->prepare("
        SELECT
            ruian_id,
            parcelni_cislo,
            ku_kod,
            ku_nazev,
            vymera,
            druh_pozemku,
            geometry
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