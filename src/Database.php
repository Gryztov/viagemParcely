<?php
declare(strict_types=1);

class Database
{
    public static function connect(): PDO
    {
        $dbPath = __DIR__ . '/../data/parcely.sqlite';

        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        self::initSchema($pdo);

        return $pdo;
    }

    private static function initSchema(PDO $pdo): void
    {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS katastralni_uzemi (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kod INTEGER UNIQUE NOT NULL,
                nazev TEXT NOT NULL,
                min_lat REAL NOT NULL,
                max_lat REAL NOT NULL,
                min_lng REAL NOT NULL,
                max_lng REAL NOT NULL,
                geometry TEXT NOT NULL
            );
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS parcely (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ruian_id INTEGER UNIQUE NOT NULL,
                parcelni_cislo TEXT NOT NULL,
                ku_kod INTEGER NOT NULL,
                ku_nazev TEXT NOT NULL,
                vymera INTEGER,
                druh_pozemku TEXT,
                zpusob_vyuziti TEXT,
                zpusob_ochrany TEXT,
                bpej TEXT,
                plati_od TEXT,
                budovy_json TEXT,
                min_lat REAL NOT NULL,
                max_lat REAL NOT NULL,
                min_lng REAL NOT NULL,
                max_lng REAL NOT NULL,
                geometry TEXT NOT NULL
            );
        ");

        $pdo->exec("
            CREATE INDEX IF NOT EXISTS idx_parcely_bbox
            ON parcely (min_lat, max_lat, min_lng, max_lng);
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS adresy (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                adresa TEXT NOT NULL,
                adresa_norm TEXT NOT NULL,
                parcela_ruian_id INTEGER NOT NULL,
                lat REAL NOT NULL,
                lng REAL NOT NULL
            );
        ");

        $pdo->exec("
            CREATE INDEX IF NOT EXISTS idx_adresy_norm
            ON adresy (adresa_norm);
        ");
    }
}