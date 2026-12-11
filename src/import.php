<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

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

const ZPUSOBY_VYUZITI_POZEMKU = [
    1  => 'Skleník, pařeniště',
    2  => 'Školka',
    3  => 'Plantáž dřevin',
    4  => 'Les jiný než hospodářský',
    5  => 'Lesní pozemek, na kterém je budova',
    6  => 'Rybník',
    7  => 'Koryto vodního toku přirozené nebo upravené',
    8  => 'Koryto vodního toku umělé',
    9  => 'Vodní nádrž přírodní',
    10 => 'Vodní nádrž umělá',
    11 => 'Zamokřená plocha',
    12 => 'Společný dvůr',
    13 => 'Zbořeniště',
    14 => 'Dráha',
    15 => 'Dálnice',
    16 => 'Silnice',
    17 => 'Ostatní komunikace',
    18 => 'Ostatní dopravní plocha',
    19 => 'Zeleň',
    20 => 'Sportoviště a rekreační plocha',
    21 => 'Hřbitov, urnový háj',
    22 => 'Kulturní a osvětová plocha',
    23 => 'Manipulační plocha',
    24 => 'Dobývací prostor',
    25 => 'Skládka',
    26 => 'Jiná plocha',
    27 => 'Neplodná půda',
    28 => 'Vodní plocha, na které je budova',
    29 => 'Fotovoltaická elektrárna',
    30 => 'Mez, stráň',
];

const ZPUSOBY_OCHRANY = [
    1  => 'Ochrana přírody a krajiny (NP, CHKO, PR, PP)',
    2  => 'Památný strom a jeho ochranné pásmo',
    3  => 'Kulturní památka / národní kulturní památka',
    4  => 'Památková rezervace',
    5  => 'Památková zóna',
    6  => 'Ochranné pásmo kulturní památky / rezervace / zóny',
    7  => 'Zemědělský půdní fond (ZPF)',
    8  => 'Pozemek určený k plnění funkcí lesa (PUPFL)',
    9  => 'Ochrana vodního díla',
    10 => 'Ochranné pásmo vodního zdroje',
    11 => 'Ochrana přírodního léčivého zdroje',
    12 => 'Chráněné ložiskové území',
    13 => 'Dobývací prostor',
    14 => 'Ochranné pásmo dráhy',
    15 => 'Ochranné pásmo pozemní komunikace',
    16 => 'Ochranné pásmo letiště',
    17 => 'Ochranné pásmo energetického zařízení',
    18 => 'Ochranné pásmo telekomunikačního zařízení',
    19 => 'Zemědělský půdní fond (ZPF)',
    20 => 'Pozemky určené k plnění funkcí lesa',
    21 => 'Rozsáhlé chráněné území (CHKO / NP)',
    22 => 'Maloplošné zvláště chráněné území',
    23 => 'Ochranné pásmo zvláště chráněného území',
    24 => 'Natura 2000',
    25 => 'Záplavové území',
    26 => 'Ochranné pásmo vodního díla',
    27 => 'Ochrana lázeňského místa',
    28 => 'Poddolované nebo sesuvné území',
    29 => 'Ochranné pásmo vojenského objektu',
];

const ZPUSOBY_VYUZITI_STAVBY = [
    1  => 'Průmyslový objekt',
    2  => 'Zemědělská usedlost',
    3  => 'Objekt k bydlení',
    4  => 'Objekt lesního hospodářství',
    5  => 'Objekt občanské vybavenosti',
    6  => 'Bytový dům',
    7  => 'Rodinný dům',
    8  => 'Stavba pro rodinnou rekreaci',
    9  => 'Stavba pro shromažďování většího počtu osob',
    10 => 'Stavba pro obchod',
    11 => 'Stavba ubytovacího zařízení',
    12 => 'Stavba pro výrobu a skladování',
    13 => 'Zemědělská stavba',
    14 => 'Stavba pro administrativu',
    15 => 'Stavba občanského vybavení',
    16 => 'Stavba technického vybavení',
    17 => 'Stavba pro dopravu',
    18 => 'Garáž',
    19 => 'Jiná stavba',
    20 => 'Víceúčelová stavba',
    21 => 'Skleník',
    22 => 'Přehrada',
    23 => 'Hráz',
    24 => 'Jez',
    25 => 'Stavba k ochraně před povodněmi',
    26 => 'Stavba hydroenergetická',
    27 => 'Jiná vodohospodářská stavba',
];

const NS_KUI = 'urn:cz:isvs:ruian:schemas:KatUzIntTypy:v1';
const NS_PAI = 'urn:cz:isvs:ruian:schemas:ParcelaIntTypy:v1';
const NS_SOI = 'urn:cz:isvs:ruian:schemas:StavObjIntTypy:v1';
const NS_AMI = 'urn:cz:isvs:ruian:schemas:AdrMistoIntTypy:v1';
const NS_ULI = 'urn:cz:isvs:ruian:schemas:UliceIntTypy:v1';
const NS_COI = 'urn:cz:isvs:ruian:schemas:CastObceIntTypy:v1';
const NS_OBI = 'urn:cz:isvs:ruian:schemas:ObecIntTypy:v1';
const NS_COM = 'urn:cz:isvs:ruian:schemas:CommonTypy:v1';

$xmlFiles = glob(__DIR__ . '/../data/raw/*.xml');
if (empty($xmlFiles)) {
    exit("Ve slozce data/raw/ nebyly nalezeny zadne XML soubory.\n");
}

$pdo = Database::connect();

$stmtKu = $pdo->prepare("
    INSERT OR REPLACE INTO katastralni_uzemi (
        kod, nazev, min_lat, max_lat, min_lng, max_lng, geometry
    ) VALUES (
        :kod, :nazev, :min_lat, :max_lat, :min_lng, :max_lng, :geometry
    )
");

$stmtParcela = $pdo->prepare("
    INSERT OR REPLACE INTO parcely (
        ruian_id, parcelni_cislo, ku_kod, ku_nazev,
        vymera, druh_pozemku, zpusob_vyuziti, zpusob_ochrany,
        bpej, plati_od, budovy_json,
        min_lat, max_lat, min_lng, max_lng, geometry
    ) VALUES (
        :ruian_id, :parcelni_cislo, :ku_kod, :ku_nazev,
        :vymera, :druh_pozemku, :zpusob_vyuziti, :zpusob_ochrany,
        :bpej, :plati_od, :budovy_json,
        :min_lat, :max_lat, :min_lng, :max_lng, :geometry
    )
");

$stmtAdresa = $pdo->prepare("
    INSERT INTO adresy (adresa, adresa_norm, parcela_ruian_id, lat, lng)
    VALUES (:adresa, :adresa_norm, :parcela_ruian_id, :lat, :lng)
");

$celkemKu = 0;
$celkemParcel = 0;
$celkemAdres = 0;

foreach ($xmlFiles as $filePath) {
    echo "Zpracovavam soubor: " . basename($filePath) . "...\n";
    echo " - Nacitam ciselniky, budovy a adresy...\n";

    $obce = [];
    $castiObce = [];
    $ulice = [];
    $kuNazvy = [];
    $stavebniObjekty = [];
    $adresniMista = [];

    // 1. průchod: číselníky, budovy a adresní místa
    $reader = new XMLReader();
    if (!$reader->open($filePath)) {
        echo "Nelze otevrit soubor: $filePath\n";
        continue;
    }

    while ($reader->read()) {
        if ($reader->nodeType !== XMLReader::ELEMENT) {
            continue;
        }

        switch ($reader->localName) {
            case 'Obec':
                $xml = simplexml_load_string($reader->readOuterXml());
                if ($xml !== false) {
                    $obi = $xml->children(NS_OBI);
                    $kod = (int) ($obi->Kod ?? 0);
                    $nazev = trim((string) ($obi->Nazev ?? ''));
                    if ($kod > 0 && $nazev !== '') {
                        $obce[$kod] = $nazev;
                    }
                }
                break;

            case 'CastObce':
                $xml = simplexml_load_string($reader->readOuterXml());
                if ($xml !== false) {
                    $coi = $xml->children(NS_COI);
                    $kod = (int) ($coi->Kod ?? 0);
                    $nazev = trim((string) ($coi->Nazev ?? ''));
                    $obecKod = (int) ($coi->Obec->children(NS_OBI)->Kod ?? 0);
                    if ($kod > 0 && $nazev !== '') {
                        $castiObce[$kod] = ['nazev' => $nazev, 'obec_kod' => $obecKod];
                    }
                }
                break;

            case 'Ulice':
                $xml = simplexml_load_string($reader->readOuterXml());
                if ($xml !== false) {
                    $uli = $xml->children(NS_ULI);
                    $kod = (int) ($uli->Kod ?? 0);
                    $nazev = trim((string) ($uli->Nazev ?? ''));
                    if ($kod > 0 && $nazev !== '') {
                        $ulice[$kod] = $nazev;
                    }
                }
                break;

            case 'KatastralniUzemi':
                $xml = simplexml_load_string($reader->readOuterXml());
                if ($xml !== false) {
                    $kui = $xml->children(NS_KUI);
                    $kod = (int) ($kui->Kod ?? 0);
                    $nazev = trim((string) ($kui->Nazev ?? ''));
                    if ($kod > 0 && $nazev !== '') {
                        $kuNazvy[$kod] = $nazev;
                    }
                }
                break;

            case 'StavebniObjekt':
                $xml = simplexml_load_string($reader->readOuterXml());
                if ($xml !== false) {
                    $soi = $xml->children(NS_SOI);
                    $soKod = (int) ($soi->Kod ?? 0);
                    if ($soKod === 0) {
                        break;
                    }

                    $cislaDomovni = [];
                    if (isset($soi->CislaDomovni)) {
                        foreach ($soi->CislaDomovni->children(NS_COM)->CisloDomovni as $cd) {
                            $val = trim((string) $cd);
                            if ($val !== '') {
                                $cislaDomovni[] = $val;
                            }
                        }
                    }

                    $parcelaIds = [];
                    $hlavniId = (int) ($soi->IdentifikacniParcela->children(NS_PAI)->Id ?? 0);
                    if ($hlavniId > 0) {
                        $parcelaIds[$hlavniId] = true;
                    }
                    if (isset($soi->DalsiParcely)) {
                        foreach ($soi->DalsiParcely->children(NS_PAI)->Parcela as $dp) {
                            $dpId = (int) ($dp->children(NS_PAI)->Id ?? 0);
                            if ($dpId > 0) {
                                $parcelaIds[$dpId] = true;
                            }
                        }
                    }

                    if (!empty($parcelaIds)) {
                        $typKod = (int) ($soi->TypStavebnihoObjektuKod ?? 1);
                        $vyuzitiKod = (int) ($soi->ZpusobVyuzitiKod ?? 0);
                        $dokonceniRaw = trim((string) ($soi->Dokonceni ?? ''));
                        $rokDokonceni = $dokonceniRaw !== '' ? substr($dokonceniRaw, 0, 4) : null;
                        $allIds = array_keys($parcelaIds);

                        $stavebniObjekty[$soKod] = [
                            'kod'              => $soKod,
                            'typ_oznaceni'     => ($typKod === 2) ? 'č.ev.' : 'č.p.',
                            'cisla_domovni'    => $cislaDomovni,
                            'vyuziti'          => ZPUSOBY_VYUZITI_STAVBY[$vyuzitiKod] ?? null,
                            'cast_obce_kod'    => (int) ($soi->CastObce->children(NS_COI)->Kod ?? 0),
                            'pocet_podlazi'    => isset($soi->PocetPodlazi) ? (int) $soi->PocetPodlazi : null,
                            'pocet_bytu'       => isset($soi->PocetBytu) ? (int) $soi->PocetBytu : null,
                            'zastavena_plocha' => isset($soi->ZastavenaPlocha) ? (int) $soi->ZastavenaPlocha : null,
                            'rok_dokonceni'    => $rokDokonceni,
                            'hlavni_parcela_id'=> $hlavniId > 0 ? $hlavniId : $allIds[0],
                            'parcela_ids'      => $allIds,
                        ];
                    }
                }
                break;

            case 'AdresniMisto':
                $xml = simplexml_load_string($reader->readOuterXml());
                if ($xml !== false) {
                    $ami = $xml->children(NS_AMI);
                    $soKod = (int) ($ami->StavebniObjekt->children(NS_SOI)->Kod ?? 0);
                    if ($soKod > 0) {
                        $lat = null;
                        $lng = null;
                        $posNodes = $xml->xpath('.//*[local-name()="AdresniBod"]//*[local-name()="pos"]');
                        if (!empty($posNodes)) {
                            $parts = preg_split('/\s+/', trim((string) $posNodes[0]));
                            if ($parts !== false && count($parts) >= 2) {
                                [$lat, $lng] = sjtskToWgs84((float) $parts[0], (float) $parts[1]);
                                $lat = round($lat, 7);
                                $lng = round($lng, 7);
                            }
                        }

                        $adresniMista[$soKod][] = [
                            'ulice_kod'      => (int) ($ami->Ulice->children(NS_ULI)->Kod ?? 0),
                            'cislo_domovni'  => trim((string) ($ami->CisloDomovni ?? '')),
                            'cislo_orient'   => trim((string) ($ami->CisloOrientacni ?? '')),
                            'cislo_orient_p' => trim((string) ($ami->CisloOrientacniPismeno ?? '')),
                            'psc'            => trim((string) ($ami->Psc ?? '')),
                            'lat'            => $lat,
                            'lng'            => $lng,
                        ];
                    }
                }
                break;
        }
    }
    $reader->close();

    // Sestavení mapy budov i seznamu adres pro vyhledávání
    $budovyPodleParcely = [];
    $adresyKImportu = [];

    foreach ($stavebniObjekty as $soKod => $so) {
        $co = $castiObce[$so['cast_obce_kod']] ?? null;
        $coNazev = $co['nazev'] ?? '';
        $obecNazev = ($co && isset($obce[$co['obec_kod']])) ? $obce[$co['obec_kod']] : '';

        $adresyText = [];
        foreach ($adresniMista[$soKod] ?? [] as $am) {
            $uliceNazev = ($am['ulice_kod'] > 0 && isset($ulice[$am['ulice_kod']])) ? $ulice[$am['ulice_kod']] : '';
            $cislo = $am['cislo_domovni'];
            if ($am['cislo_orient'] !== '') {
                $cislo .= '/' . $am['cislo_orient'] . $am['cislo_orient_p'];
            }

            $psc = strlen($am['psc']) === 5
                ? substr($am['psc'], 0, 3) . ' ' . substr($am['psc'], 3)
                : $am['psc'];

            $radek1 = $uliceNazev !== ''
                ? trim("$uliceNazev $cislo")
                : trim(($coNazev !== '' ? $coNazev : $obecNazev) . " {$so['typ_oznaceni']} $cislo");

            $castObceCast = ($uliceNazev !== '' && $coNazev !== '' && $coNazev !== $obecNazev) ? "$coNazev, " : '';
            $radek2 = trim("$psc $castObceCast$obecNazev");

            $plnaAdresa = $radek2 !== '' ? "$radek1, $radek2" : $radek1;
            if ($plnaAdresa !== '' && !in_array($plnaAdresa, $adresyText, true)) {
                $adresyText[] = $plnaAdresa;
                $adresyKImportu[] = [
                    'adresa'           => $plnaAdresa,
                    'adresa_norm'      => normalizeSearchText($plnaAdresa),
                    'parcela_ruian_id' => $so['hlavni_parcela_id'],
                    'lat'              => $am['lat'],
                    'lng'              => $am['lng'],
                ];
            }
        }

        $budovaData = [
            'cislo_budovy'     => !empty($so['cisla_domovni'])
                ? $so['typ_oznaceni'] . ' ' . implode(', ', $so['cisla_domovni'])
                : null,
            'vyuziti'          => $so['vyuziti'],
            'pocet_podlazi'    => $so['pocet_podlazi'],
            'pocet_bytu'       => $so['pocet_bytu'],
            'zastavena_plocha' => $so['zastavena_plocha'],
            'rok_dokonceni'    => $so['rok_dokonceni'],
            'adresy'           => $adresyText,
        ];

        foreach ($so['parcela_ids'] as $pId) {
            $budovyPodleParcely[$pId][] = $budovaData;
        }
    }

    unset($stavebniObjekty, $adresniMista);
    echo " - Ukladam katastralni uzemi, parcely a adresy do databaze...\n";

    // 2. průchod: geometrie KÚ a parcel
    $reader = new XMLReader();
    $reader->open($filePath);

    $pdo->beginTransaction();

    $stredyParcel = [];

    while ($reader->read()) {
        if ($reader->nodeType !== XMLReader::ELEMENT) {
            continue;
        }

        if ($reader->localName === 'KatastralniUzemi') {
            $kuXml = simplexml_load_string($reader->readOuterXml());
            if ($kuXml === false) {
                continue;
            }

            $kui = $kuXml->children(NS_KUI);
            $kod = (int) ($kui->Kod ?? 0);
            $nazev = trim((string) ($kui->Nazev ?? ''));

            if ($kod > 0 && $nazev !== '') {
                $kuHranice = $kui->Geometrie->OriginalniHranice ?? $kui->Geometrie->GeneralizovaneHranice ?? null;
                $minLat = 90.0;
                $maxLat = -90.0;
                $minLng = 180.0;
                $maxLng = -180.0;
                $geoJson = extractGeoJsonGeometry($kuHranice, $minLat, $maxLat, $minLng, $maxLng);

                if ($geoJson !== null) {
                    $stmtKu->execute([
                        ':kod'      => $kod,
                        ':nazev'    => $nazev,
                        ':min_lat'  => $minLat,
                        ':max_lat'  => $maxLat,
                        ':min_lng'  => $minLng,
                        ':max_lng'  => $maxLng,
                        ':geometry' => json_encode($geoJson, JSON_THROW_ON_ERROR),
                    ]);
                    $celkemKu++;
                }
            }
            continue;
        }

        if ($reader->localName === 'Parcela') {
            $parcelaXml = simplexml_load_string($reader->readOuterXml());
            if ($parcelaXml === false) {
                continue;
            }

            $pai = $parcelaXml->children(NS_PAI);
            $ruianId = (int) ($pai->Id ?? 0);
            if ($ruianId === 0) {
                continue;
            }

            $druhCislovani = (int) ($pai->DruhCislovaniKod ?? 2);
            $kmenove = (string) ($pai->KmenoveCislo ?? '');
            $poddeleni = (string) ($pai->PoddeleniCisla ?? '');
            $prefix = ($druhCislovani === 1) ? 'st. ' : '';
            $parcelniCislo = $prefix . $kmenove . ($poddeleni !== '' ? '/' . $poddeleni : '');

            $kuKod = (int) ($pai->KatastralniUzemi->children(NS_KUI)->Kod ?? 0);
            $kuNazev = $kuNazvy[$kuKod] ?? ('KÚ ' . $kuKod);
            $vymera = isset($pai->VymeraParcely) ? (int) $pai->VymeraParcely : null;
            $druhKod = (int) ($pai->DruhPozemkuKod ?? 0);
            $druhPozemku = DRUHY_POZEMKU[$druhKod] ?? 'Neuvedeno';

            $vyuzitiKod = (int) ($pai->ZpusobyVyuzitiPozemku ?? 0);
            $zpusobVyuziti = $vyuzitiKod > 0 ? (ZPUSOBY_VYUZITI_POZEMKU[$vyuzitiKod] ?? "Kód $vyuzitiKod") : null;

            $ochrany = [];
            if (isset($pai->ZpusobyOchranyPozemku)) {
                foreach ($pai->ZpusobyOchranyPozemku->children(NS_COM)->ZpusobOchrany as $zo) {
                    $oKod = (int) ($zo->children(NS_COM)->Kod ?? 0);
                    if ($oKod > 0) {
                        $popis = ZPUSOBY_OCHRANY[$oKod] ?? "Ochrana kód $oKod";
                        if (!in_array($popis, $ochrany, true)) {
                            $ochrany[] = $popis;
                        }
                    }
                }
            }
            $zpusobOchrany = !empty($ochrany) ? implode(', ', $ochrany) : null;

            $bpejList = [];
            if (isset($pai->BonitovaneDily)) {
                foreach ($pai->BonitovaneDily->children(NS_COM)->BonitovanyDil as $bd) {
                    $bdCom = $bd->children(NS_COM);
                    $bKod = trim((string) ($bdCom->BonitovanaJednotkaKod ?? ''));
                    $bVymera = (int) ($bdCom->Vymera ?? 0);
                    if ($bKod !== '') {
                        $fmtKod = strlen($bKod) === 5
                            ? $bKod[0] . '.' . substr($bKod, 1, 2) . '.' . substr($bKod, 3, 2)
                            : $bKod;
                        $bpejList[] = $bVymera > 0 ? "$fmtKod ($bVymera m²)" : $fmtKod;
                    }
                }
            }
            $bpej = !empty($bpejList) ? implode(', ', $bpejList) : null;

            $platiOdRaw = trim((string) ($pai->PlatiOd ?? ''));
            $platiOd = null;
            if ($platiOdRaw !== '') {
                $ts = strtotime($platiOdRaw);
                $platiOd = $ts !== false ? date('j. n. Y', $ts) : substr($platiOdRaw, 0, 10);
            }

            $budovy = $budovyPodleParcely[$ruianId] ?? null;
            $budovyJson = !empty($budovy)
                ? json_encode($budovy, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                : null;

            $hraniceNode = $pai->Geometrie->OriginalniHranice ?? $pai->Geometrie->GeneralizovaneHranice ?? null;
            $minLat = 90.0;
            $maxLat = -90.0;
            $minLng = 180.0;
            $maxLng = -180.0;
            $geoJsonGeometry = extractGeoJsonGeometry($hraniceNode, $minLat, $maxLat, $minLng, $maxLng);

            if ($geoJsonGeometry === null) {
                continue;
            }

            $stredyParcel[$ruianId] = [
                round(($minLat + $maxLat) / 2, 7),
                round(($minLng + $maxLng) / 2, 7),
            ];

            $stmtParcela->execute([
                ':ruian_id'       => $ruianId,
                ':parcelni_cislo' => $parcelniCislo,
                ':ku_kod'         => $kuKod,
                ':ku_nazev'       => $kuNazev,
                ':vymera'         => $vymera,
                ':druh_pozemku'   => $druhPozemku,
                ':zpusob_vyuziti' => $zpusobVyuziti,
                ':zpusob_ochrany' => $zpusobOchrany,
                ':bpej'           => $bpej,
                ':plati_od'       => $platiOd,
                ':budovy_json'    => $budovyJson,
                ':min_lat'        => $minLat,
                ':max_lat'        => $maxLat,
                ':min_lng'        => $minLng,
                ':max_lng'        => $maxLng,
                ':geometry'       => json_encode($geoJsonGeometry, JSON_THROW_ON_ERROR),
            ]);

            $celkemParcel++;
        }
    }

    foreach ($adresyKImportu as $adr) {
        $pId = $adr['parcela_ruian_id'];
        if (!isset($stredyParcel[$pId])) {
            continue;
        }
        $lat = $adr['lat'] ?? $stredyParcel[$pId][0];
        $lng = $adr['lng'] ?? $stredyParcel[$pId][1];

        $stmtAdresa->execute([
            ':adresa'           => $adr['adresa'],
            ':adresa_norm'      => $adr['adresa_norm'],
            ':parcela_ruian_id' => $pId,
            ':lat'              => $lat,
            ':lng'              => $lng,
        ]);
        $celkemAdres++;
    }

    $pdo->commit();
    $reader->close();
}

echo "Hotovo! Katastralnich uzemi: $celkemKu, parcel: $celkemParcel, adres: $celkemAdres\n";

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

function extractGeoJsonGeometry(?SimpleXMLElement $hraniceNode, float &$minLat, float &$maxLat, float &$minLng, float &$maxLng): ?array
{
    if ($hraniceNode === null) {
        return null;
    }

    $gmlPolygons = $hraniceNode->xpath('.//*[local-name()="Polygon" or local-name()="PolygonPatch"]');
    if (empty($gmlPolygons)) {
        return null;
    }

    $polygonsCoords = [];

    foreach ($gmlPolygons as $polyNode) {
        $rings = [];

        $exteriors = $polyNode->xpath('./*[local-name()="exterior"]');
        if (!empty($exteriors)) {
            $outerRing = parseBoundaryToRing($exteriors[0], $minLat, $maxLat, $minLng, $maxLng);
            if (!empty($outerRing)) {
                $rings[] = $outerRing;
            }
        }

        if (!empty($rings)) {
            $interiors = $polyNode->xpath('./*[local-name()="interior"]');
            foreach ($interiors as $interiorNode) {
                $holeRing = parseBoundaryToRing($interiorNode, $minLat, $maxLat, $minLng, $maxLng);
                if (!empty($holeRing)) {
                    $rings[] = $holeRing;
                }
            }
            $polygonsCoords[] = $rings;
        }
    }

    if (empty($polygonsCoords)) {
        return null;
    }

    return count($polygonsCoords) === 1
        ? ['type' => 'Polygon', 'coordinates' => $polygonsCoords[0]]
        : ['type' => 'MultiPolygon', 'coordinates' => $polygonsCoords];
}

function parseBoundaryToRing(SimpleXMLElement $boundaryNode, float &$minLat, float &$maxLat, float &$minLng, float &$maxLng): array
{
    $segments = $boundaryNode->xpath(
        './/*[local-name()="LinearRing" or local-name()="LineString" or local-name()="LineStringSegment" or local-name()="Arc" or local-name()="ArcString" or local-name()="Circle"]'
    );

    if (empty($segments)) {
        return [];
    }

    $chains = [];

    foreach ($segments as $seg) {
        $segType = $seg->getName();
        $rawPoints = extractSegmentPoints($seg);
        if (count($rawPoints) < 2) {
            continue;
        }

        if ($segType === 'Arc' || $segType === 'ArcString' || $segType === 'Circle') {
            $segPoints = interpolateArcPoints($rawPoints, $segType === 'Circle');
        } else {
            $segPoints = $rawPoints;
        }

        $reverseAttr = $seg->xpath('ancestor::*[@orientation="-"][1]');
        if (!empty($reverseAttr)) {
            $segPoints = array_reverse($segPoints);
        }

        if (count($segPoints) >= 2) {
            $chains[] = $segPoints;
        }
    }

    if (empty($chains)) {
        return [];
    }

    $sjtskPoints = array_shift($chains);

    while (!empty($chains)) {
        $currentEnd = end($sjtskPoints);
        $bestIdx = 0;
        $bestReverse = false;
        $bestDist = INF;

        foreach ($chains as $idx => $chain) {
            $start = $chain[0];
            $end = end($chain);

            $distStart = hypot($currentEnd[0] - $start[0], $currentEnd[1] - $start[1]);
            if ($distStart < $bestDist) {
                $bestDist = $distStart;
                $bestIdx = $idx;
                $bestReverse = false;
            }

            $distEnd = hypot($currentEnd[0] - $end[0], $currentEnd[1] - $end[1]);
            if ($distEnd < $bestDist) {
                $bestDist = $distEnd;
                $bestIdx = $idx;
                $bestReverse = true;
            }

            if ($bestDist < 0.005) {
                break;
            }
        }

        $nextChain = $chains[$bestIdx];
        array_splice($chains, $bestIdx, 1);

        if ($bestReverse) {
            $nextChain = array_reverse($nextChain);
        }

        foreach ($nextChain as $pt) {
            $last = end($sjtskPoints);
            if ($last !== false && abs($last[0] - $pt[0]) < 0.001 && abs($last[1] - $pt[1]) < 0.001) {
                continue;
            }
            $sjtskPoints[] = $pt;
        }
    }

    if (count($sjtskPoints) < 3) {
        return [];
    }

    $first = $sjtskPoints[0];
    $last = end($sjtskPoints);
    if (abs($first[0] - $last[0]) >= 0.001 || abs($first[1] - $last[1]) >= 0.001) {
        $sjtskPoints[] = $first;
    }

    if (count($sjtskPoints) < 4) {
        return [];
    }

    $ring = [];
    foreach ($sjtskPoints as [$xGml, $yGml]) {
        [$lat, $lng] = sjtskToWgs84($xGml, $yGml);

        if ($lat < $minLat) $minLat = $lat;
        if ($lat > $maxLat) $maxLat = $lat;
        if ($lng < $minLng) $minLng = $lng;
        if ($lng > $maxLng) $maxLng = $lng;

        $ring[] = [round($lng, 7), round($lat, 7)];
    }

    return $ring;
}

function extractSegmentPoints(SimpleXMLElement $seg): array
{
    $coordNodes = $seg->xpath('./*[local-name()="posList" or local-name()="pos"]');
    if (empty($coordNodes)) {
        return [];
    }

    $nums = [];
    foreach ($coordNodes as $node) {
        $parts = preg_split('/\s+/', trim((string) $node));
        if ($parts !== false) {
            foreach ($parts as $p) {
                if ($p !== '') {
                    $nums[] = (float) $p;
                }
            }
        }
    }

    $points = [];
    for ($i = 0; $i + 1 < count($nums); $i += 2) {
        $points[] = [$nums[$i], $nums[$i + 1]];
    }

    return $points;
}

function interpolateArcPoints(array $pts, bool $isCircle = false, int $steps = 12): array
{
    $result = [];

    for ($i = 0; $i + 2 < count($pts); $i += 2) {
        [$x1, $y1] = $pts[$i];
        [$x2, $y2] = $pts[$i + 1];
        [$x3, $y3] = $pts[$i + 2];

        $d = 2 * ($x1 * ($y2 - $y3) + $x2 * ($y3 - $y1) + $x3 * ($y1 - $y2));
        if (abs($d) < 1e-6) {
            $result[] = [$x1, $y1];
            $result[] = [$x2, $y2];
            $result[] = [$x3, $y3];
            continue;
        }

        $s1 = $x1 * $x1 + $y1 * $y1;
        $s2 = $x2 * $x2 + $y2 * $y2;
        $s3 = $x3 * $x3 + $y3 * $y3;

        $cx = ($s1 * ($y2 - $y3) + $s2 * ($y3 - $y1) + $s3 * ($y1 - $y2)) / $d;
        $cy = ($s1 * ($x3 - $x2) + $s2 * ($x1 - $x3) + $s3 * ($x2 - $x1)) / $d;
        $r = hypot($x1 - $cx, $y1 - $cy);

        $a1 = atan2($y1 - $cy, $x1 - $cx);
        $a2 = atan2($y2 - $cy, $x2 - $cx);
        $a3 = atan2($y3 - $cy, $x3 - $cx);

        if ($isCircle) {
            $sweep = 2 * M_PI;
            $totalSteps = $steps * 2;
        } else {
            $d12 = fmod($a2 - $a1 + 4 * M_PI, 2 * M_PI);
            $d13 = fmod($a3 - $a1 + 4 * M_PI, 2 * M_PI);
            $sweep = ($d12 < $d13) ? $d13 : -((2 * M_PI) - $d13);
            $totalSteps = $steps;
        }

        for ($s = 0; $s <= $totalSteps; $s++) {
            $angle = $a1 + ($sweep * $s / $totalSteps);
            $result[] = [$cx + $r * cos($angle), $cy + $r * sin($angle)];
        }
    }

    return $result;
}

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
        $t = exp((1 / $alfa) * log(tan($U / 2 + M_PI / 4) / $k)) * pow((1 + $esinB) / (1 - $esinB), $e / 2);
        $B = 2 * atan($t) - M_PI / 2;
    }

    $sinB = sin($B);
    $cosB = cos($B);
    $N = $a / sqrt(1 - $e * $e * $sinB * $sinB);

    $Xb = $N * $cosB * cos($L);
    $Yb = $N * $cosB * sin($L);
    $Zb = $N * (1 - $e * $e) * $sinB;

    $dx = 570.8285;
    $dy = 85.6769;
    $dz = 462.842;
    $wx = 4.9984 / 3600 * M_PI / 180;
    $wy = 1.5867 / 3600 * M_PI / 180;
    $wz = 5.2611 / 3600 * M_PI / 180;
    $m = 3.5623e-6;

    $Xw = $dx + (1 + $m) * ($Xb - $wz * $Yb + $wy * $Zb);
    $Yw = $dy + (1 + $m) * ($wz * $Xb + $Yb - $wx * $Zb);
    $Zw = $dz + (1 + $m) * (-$wy * $Xb + $wx * $Yb + $Zb);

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