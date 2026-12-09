<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

// Číselník druhů pozemků podle ČÚZK
const DRUHY_POZEMKU = [
    2  => 'Orná půda',
    3  => 'Chmelnice',
    4  => 'Vinice',
    5  => 'Zahrada',
    6  => 'Ovocný sad',
    7  => 'Trvalý travní porost',
    10 => 'Lesní pozemek',
    11 => 'Vodní plocha',
    13 => 'Zastavěná plocha a nádvoří',
    14 => 'Ostatní plocha',
];

$xmlFiles = glob(__DIR__ . '/../data/raw/*.xml');
if (empty($xmlFiles)) {
    exit("Ve slozce data/raw/ nebyly nalezeny zadne XML soubory.\n");
}

$pdo = Database::connect();

$stmt = $pdo->prepare("
    INSERT OR REPLACE INTO parcely (
        ruian_id, parcelni_cislo, ku_kod, ku_nazev,
        vymera, druh_pozemku, min_lat, max_lat, min_lng, max_lng, geometry
    ) VALUES (
        :ruian_id, :parcelni_cislo, :ku_kod, :ku_nazev,
        :vymera, :druh_pozemku, :min_lat, :max_lat, :min_lng, :max_lng, :geometry
    )
");

$kuNazvy = [];
$celkemImportovano = 0;

foreach ($xmlFiles as $filePath) {
    echo "Zpracovavam soubor: " . basename($filePath) . "...\n";

    $reader = new XMLReader();
    if (!$reader->open($filePath)) {
        echo "Nelze otevrit soubor: $filePath\n";
        continue;
    }

    // Hromadný zápis v jedné transakci zrychlí SQLite z minut na zlomky sekundy
    $pdo->beginTransaction();

    while ($reader->read()) {
        if ($reader->nodeType !== XMLReader::ELEMENT) {
            continue;
        }

        // 1. Zapamatujeme si názvy katastrálních území (v XML jsou před parcelami)
        if ($reader->localName === 'KatastralniUzemi') {
            $kuXml = simplexml_load_string($reader->readOuterXml());
            if ($kuXml !== false) {
                $kui = $kuXml->children('urn:cz:isvs:ruian:schemas:KatUzIntTypy:v1');
                $kod = (int) ($kui->Kod ?? 0);
                $nazev = trim((string) ($kui->Nazev ?? ''));
                if ($kod > 0 && $nazev !== '') {
                    $kuNazvy[$kod] = $nazev;
                }
            }
            $reader->next();
            continue;
        }

        // 2. Zpracování konkrétní parcely
        if ($reader->localName === 'Parcela') {
            $parcelaXml = simplexml_load_string($reader->readOuterXml());
            if ($parcelaXml === false) {
                $reader->next();
                continue;
            }

            $pai = $parcelaXml->children('urn:cz:isvs:ruian:schemas:ParcelaIntTypy:v1');
            $ruianId = (int) ($pai->Id ?? 0);
            if ($ruianId === 0) {
                $reader->next();
                continue;
            }

            // Sestavení parcelního čísla (např. "2371", "2371/2" nebo "st. 45")
            $druhCislovani = (int) ($pai->DruhCislovaniKod ?? 2);
            $kmenove = (string) ($pai->KmenoveCislo ?? '');
            $poddeleni = (string) ($pai->PoddeleniCisla ?? '');
            $prefix = ($druhCislovani === 1) ? 'st. ' : '';
            $parcelniCislo = $prefix . $kmenove . ($poddeleni !== '' ? '/' . $poddeleni : '');

            $kuKod = (int) ($pai->KatastralniUzemi->children('urn:cz:isvs:ruian:schemas:KatUzIntTypy:v1')->Kod ?? 0);
            $kuNazev = $kuNazvy[$kuKod] ?? ('KÚ ' . $kuKod);
            $vymera = isset($pai->VymeraParcely) ? (int) $pai->VymeraParcely : null;
            $druhKod = (int) ($pai->DruhPozemkuKod ?? 0);
            $druhPozemku = DRUHY_POZEMKU[$druhKod] ?? 'Neuvedeno';

            // Načtení souřadnic hranic (Polygon nebo MultiPolygon)
            $hraniceNode = $pai->Geometrie->OriginalniHranice ?? null;
            if ($hraniceNode === null) {
                $reader->next();
                continue;
            }

            $gmlPolygons = $hraniceNode->xpath('.//*[local-name()="Polygon"]');
            if (empty($gmlPolygons)) {
                $reader->next();
                continue;
            }

            $minLat = 90.0;
            $maxLat = -90.0;
            $minLng = 180.0;
            $maxLng = -180.0;
            $polygonsCoords = [];

            foreach ($gmlPolygons as $polyNode) {
                $rings = [];
                $posLists = $polyNode->xpath('.//*[local-name()="posList"]');

                foreach ($posLists as $posListNode) {
                    $ring = parsePosListToWgs84((string) $posListNode, $minLat, $maxLat, $minLng, $maxLng);
                    if (!empty($ring)) {
                        $rings[] = $ring;
                    }
                }

                if (!empty($rings)) {
                    $polygonsCoords[] = $rings;
                }
            }

            if (empty($polygonsCoords)) {
                $reader->next();
                continue;
            }

            $geoJsonGeometry = count($polygonsCoords) === 1
                ? ['type' => 'Polygon', 'coordinates' => $polygonsCoords[0]]
                : ['type' => 'MultiPolygon', 'coordinates' => $polygonsCoords];

            $stmt->execute([
                ':ruian_id'       => $ruianId,
                ':parcelni_cislo' => $parcelniCislo,
                ':ku_kod'         => $kuKod,
                ':ku_nazev'       => $kuNazev,
                ':vymera'         => $vymera,
                ':druh_pozemku'   => $druhPozemku,
                ':min_lat'        => $minLat,
                ':max_lat'        => $maxLat,
                ':min_lng'        => $minLng,
                ':max_lng'        => $maxLng,
                ':geometry'       => json_encode($geoJsonGeometry, JSON_THROW_ON_ERROR),
            ]);

            $celkemImportovano++;
            $reader->next();
        }
    }

    $pdo->commit();
    $reader->close();
}

echo "Hotovo! Celkem importovano parcel: $celkemImportovano\n";

/**
 * Převede řetězec souřadnic S-JTSK (Křovák) na pole GPS [lng, lat] pro GeoJSON
 * a zároveň aktualizuje ohraničující obdélník parcely.
 */
function parsePosListToWgs84(string $posList, float &$minLat, float &$maxLat, float &$minLng, float &$maxLng): array
{
    $nums = preg_split('/\s+/', trim($posList));
    if ($nums === false || count($nums) < 6) {
        return [];
    }

    $ring = [];
    $count = count($nums);

    for ($i = 0; $i < $count - 1; $i += 2) {
        [$lat, $lng] = sjtskToWgs84((float) $nums[$i], (float) $nums[$i + 1]);

        if ($lat < $minLat) $minLat = $lat;
        if ($lat > $maxLat) $maxLat = $lat;
        if ($lng < $minLng) $minLng = $lng;
        if ($lng > $maxLng) $maxLng = $lng;

        // GeoJSON vyžaduje pořadí [zeměpisná délka, zeměpisná šířka]
        $ring[] = [round($lng, 7), round($lat, 7)];
    }

    return $ring;
}

/**
 * Přepočet souřadnic z českého systému S-JTSK (EPSG:5514) na WGS84 (GPS).
 */
function sjtskToWgs84(float $xGml, float $yGml): array
{
    $X = -$yGml;
    $Y = -$xGml;

    $a = 6377397.15508;
    $e = 0.081696831215303;
    $n = 0.97992470462083;
    $rho0 = 12310230.12797036;
    $sinUQ = 0.863499969506341;
    $cosUQ = 0.504348889819882;
    $sinVQ = 0.420215144586493;
    $cosVQ = 0.907424504992097;
    $alfa = 1.000597498371542;
    $k = 1.003419163966575;

    $ro = sqrt($X * $X + $Y * $Y);
    $epsilon = 2 * atan($Y / ($ro + $X));
    $D = $epsilon / $n;
    $S = 2 * atan(exp(1 / $n * log($rho0 / $ro))) - M_PI / 2;

    $sinS = sin($S);
    $cosS = cos($S);
    $sinU = $sinUQ * $sinS - $cosUQ * $cosS * cos($D);
    $cosU = sqrt(1 - $sinU * $sinU);

    $sinDV = sin($D) * $cosS / $cosU;
    $cosDV = ($sinS - $sinUQ * $sinU) / ($cosUQ * $cosU);
    $DV = atan2($sinDV, $cosDV);

    $VQ = atan2($sinVQ, $cosVQ);
    $V = $VQ - $DV;

    $L = $V / $alfa;
    $U = asin($sinU);

    $B = $U;
    for ($i = 0; $i < 5; $i++) {
        $esinB = $e * sin($B);
        $t = exp((1 / $alfa) * log(tan($U / 2 + M_PI / 4) / $k * pow((1 + $esinB) / (1 - $esinB), $e / 2)));
        $B = 2 * atan($t) - M_PI / 2;
    }

    // Převod z Besselova elipsoidu do 3D kartézských souřadnic
    $sinB = sin($B);
    $cosB = cos($B);
    $N = $a / sqrt(1 - $e * $e * $sinB * $sinB);

    $Xb = $N * $cosB * cos($L);
    $Yb = $N * $cosB * sin($L);
    $Zb = $N * (1 - $e * $e) * $sinB;

    // 7-prvková Helmertova transformace (ČÚZK parametry S-JTSK -> WGS84)
    $dx = 570.8285;
    $dy = 85.6769;
    $dz = 462.842;
    $wx = 4.9984 / 3600 * M_PI / 180;
    $wy = 1.5867 / 3600 * M_PI / 180;
    $wz = 5.2611 / 3600 * M_PI / 180;
    $m = 3.5623e-6;

    $Xw = $dx + (1 + $m) * ($Xb + $wz * $Yb - $wy * $Zb);
    $Yw = $dy + (1 + $m) * (-$wz * $Xb + $Yb + $wx * $Zb);
    $Zw = $dz + (1 + $m) * ($wy * $Xb - $wx * $Yb + $Zb);

    // Převod z 3D souřadnic na WGS84 GPS (lat, lng)
    $aw = 6378137.0;
    $fw = 1 / 298.257223563;
    $ew2 = 2 * $fw - $fw * $fw;

    $lng = atan2($Yw, $Xw) * 180 / M_PI;
    $p = sqrt($Xw * $Xw + $Yw * $Yw);
    $lat = atan2($Zw, $p * (1 - $ew2));

    for ($i = 0; $i < 5; $i++) {
        $Nw = $aw / sqrt(1 - $ew2 * sin($lat) * sin($lat));
        $lat = atan2($Zw + $ew2 * $Nw * sin($lat), $p);
    }

    return [$lat * 180 / M_PI, $lng];
}