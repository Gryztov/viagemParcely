<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

$pdo = Database::connect();

$pdo->exec("DROP TABLE IF EXISTS katastralni_uzemi");
$pdo->exec("
    CREATE TABLE katastralni_uzemi (
        ku_nazev TEXT PRIMARY KEY,
        pocet_parcel INTEGER NOT NULL,
        geometry TEXT NOT NULL
    );
");

echo "Generuji obrysy katastralnich uzemi...\n";

$stmt = $pdo->query("SELECT ku_nazev, geometry FROM parcely");
$parcelyPodleKu = [];

while ($row = $stmt->fetch()) {
    $kuNazev = trim((string) $row['ku_nazev']);
    if ($kuNazev !== '') {
        $parcelyPodleKu[$kuNazev][] = $row['geometry'];
    }
}

$insertStmt = $pdo->prepare("
    INSERT INTO katastralni_uzemi (ku_nazev, pocet_parcel, geometry)
    VALUES (:ku_nazev, :pocet_parcel, :geometry)
");

$pdo->beginTransaction();

foreach ($parcelyPodleKu as $kuNazev => $geometriesJson) {
    $outerGeoJson = dissolveKuPolygons($geometriesJson);
    if ($outerGeoJson === null) {
        continue;
    }

    $insertStmt->execute([
        ':ku_nazev'     => $kuNazev,
        ':pocet_parcel' => count($geometriesJson),
        ':geometry'     => json_encode($outerGeoJson, JSON_THROW_ON_ERROR),
    ]);

    echo sprintf(" - %s (%d parcel)\n", $kuNazev, count($geometriesJson));
}

$pdo->commit();
echo "Hotovo!\n";

function dissolveKuPolygons(array $geometriesJson): ?array
{
    $rings = [];
    $vertexMap = [];
    $grid = [];
    $cellSize = 0.002;

    foreach ($geometriesJson as $jsonStr) {
        $geo = json_decode($jsonStr, true);
        if (!is_array($geo) || empty($geo['coordinates'])) {
            continue;
        }

        $polygons = ($geo['type'] === 'Polygon') ? [$geo['coordinates']] : $geo['coordinates'];

        foreach ($polygons as $poly) {
            foreach ($poly as $ringIdx => $ring) {
                if (count($ring) < 4) {
                    continue;
                }

                $area = ringSignedArea($ring);
                if ($ringIdx === 0 && $area < 0) {
                    $ring = array_reverse($ring);
                } elseif ($ringIdx > 0 && $area > 0) {
                    $ring = array_reverse($ring);
                }

                $rings[] = $ring;

                foreach ($ring as $pt) {
                    $key = pointKey($pt[0], $pt[1]);
                    if (!isset($vertexMap[$key])) {
                        $vertexMap[$key] = [$pt[0], $pt[1]];
                        $gx = (int) floor($pt[0] / $cellSize);
                        $gy = (int) floor($pt[1] / $cellSize);
                        $grid["$gx:$gy"][] = [$pt[0], $pt[1]];
                    }
                }
            }
        }
    }

    $edgeCounts = [];

    foreach ($rings as $ring) {
        $n = count($ring);
        for ($i = 0; $i < $n - 1; $i++) {
            $segments = splitEdgeAtVertices($ring[$i], $ring[$i + 1], $grid, $cellSize);

            for ($s = 0; $s < count($segments) - 1; $s++) {
                $k1 = pointKey($segments[$s][0], $segments[$s][1]);
                $k2 = pointKey($segments[$s + 1][0], $segments[$s + 1][1]);
                if ($k1 === $k2) {
                    continue;
                }

                $revKey = $k2 . '|' . $k1;
                if (!empty($edgeCounts[$revKey])) {
                    $edgeCounts[$revKey]--;
                    if ($edgeCounts[$revKey] === 0) {
                        unset($edgeCounts[$revKey]);
                    }
                } else {
                    $fwdKey = $k1 . '|' . $k2;
                    $edgeCounts[$fwdKey] = ($edgeCounts[$fwdKey] ?? 0) + 1;
                }
            }
        }
    }

    $outgoing = [];
    foreach ($edgeCounts as $edgeKey => $count) {
        [$k1, $k2] = explode('|', $edgeKey);
        for ($c = 0; $c < $count; $c++) {
            $outgoing[$k1][] = $k2;
        }
    }

    $exteriorRings = [];
    $holeRings = [];

    while (!empty($outgoing)) {
        $startKey = array_key_first($outgoing);
        $currKey = $startKey;
        $chain = [$vertexMap[$startKey]];

        while (!empty($outgoing[$currKey])) {
            $nextKey = array_shift($outgoing[$currKey]);
            if (empty($outgoing[$currKey])) {
                unset($outgoing[$currKey]);
            }
            $chain[] = $vertexMap[$nextKey];
            $currKey = $nextKey;
            if ($currKey === $startKey) {
                break;
            }
        }

        if (count($chain) < 4) {
            continue;
        }

        $area = ringSignedArea($chain);
        if (abs($area) < 1e-10) {
            continue;
        }

        if ($area > 0) {
            $exteriorRings[] = $chain;
        } else {
            $holeRings[] = $chain;
        }
    }

    if (empty($exteriorRings)) {
        return null;
    }

    $polygons = [];
    foreach ($exteriorRings as $ext) {
        $poly = [$ext];
        $extBbox = ringBbox($ext);
        foreach ($holeRings as $hIdx => $hole) {
            $pt = $hole[0];
            if ($pt[0] >= $extBbox[0] && $pt[0] <= $extBbox[1] && $pt[1] >= $extBbox[2] && $pt[1] <= $extBbox[3]) {
                $poly[] = $hole;
                unset($holeRings[$hIdx]);
            }
        }
        $polygons[] = $poly;
    }

    return count($polygons) === 1
        ? ['type' => 'Polygon', 'coordinates' => $polygons[0]]
        : ['type' => 'MultiPolygon', 'coordinates' => $polygons];
}

function splitEdgeAtVertices(array $a, array $b, array $grid, float $cellSize): array
{
    $dx = $b[0] - $a[0];
    $dy = $b[1] - $a[1];
    $lenSq = $dx * $dx + $dy * $dy;
    if ($lenSq < 1e-16) {
        return [$a, $b];
    }

    $minX = min($a[0], $b[0]) - 1e-6;
    $maxX = max($a[0], $b[0]) + 1e-6;
    $minY = min($a[1], $b[1]) - 1e-6;
    $maxY = max($a[1], $b[1]) + 1e-6;

    $gx0 = (int) floor($minX / $cellSize);
    $gx1 = (int) floor($maxX / $cellSize);
    $gy0 = (int) floor($minY / $cellSize);
    $gy1 = (int) floor($maxY / $cellSize);

    $splits = [];
    for ($gx = $gx0; $gx <= $gx1; $gx++) {
        for ($gy = $gy0; $gy <= $gy1; $gy++) {
            if (empty($grid["$gx:$gy"])) {
                continue;
            }
            foreach ($grid["$gx:$gy"] as $p) {
                if ($p[0] < $minX || $p[0] > $maxX || $p[1] < $minY || $p[1] > $maxY) {
                    continue;
                }
                $t = (($p[0] - $a[0]) * $dx + ($p[1] - $a[1]) * $dy) / $lenSq;
                if ($t <= 1e-6 || $t >= 1.0 - 1e-6) {
                    continue;
                }
                $projX = $a[0] + $t * $dx;
                $projY = $a[1] + $t * $dy;
                if ((($p[0] - $projX) ** 2 + ($p[1] - $projY) ** 2) < 9e-14) {
                    $splits[] = [$t, $p];
                }
            }
        }
    }

    if (empty($splits)) {
        return [$a, $b];
    }

    usort($splits, static fn($x, $y) => $x[0] <=> $y[0]);

    $result = [$a];
    foreach ($splits as [, $pt]) {
        $result[] = $pt;
    }
    $result[] = $b;

    return $result;
}

function pointKey(float $lng, float $lat): string
{
    return sprintf('%.7f,%.7f', $lng, $lat);
}

function ringSignedArea(array $ring): float
{
    $area = 0.0;
    $n = count($ring);
    for ($i = 0; $i < $n - 1; $i++) {
        $area += ($ring[$i][0] * $ring[$i + 1][1]) - ($ring[$i + 1][0] * $ring[$i][1]);
    }
    return $area * 0.5;
}

function ringBbox(array $ring): array
{
    $minLng = 180.0;
    $maxLng = -180.0;
    $minLat = 90.0;
    $maxLat = -90.0;
    foreach ($ring as $pt) {
        if ($pt[0] < $minLng) $minLng = $pt[0];
        if ($pt[0] > $maxLng) $maxLng = $pt[0];
        if ($pt[1] < $minLat) $minLat = $pt[1];
        if ($pt[1] > $maxLat) $maxLat = $pt[1];
    }
    return [$minLng, $maxLng, $minLat, $maxLat];
}