<?php

declare(strict_types=1);

/**
 * Löst die bisher hart codierten Spielbalance-Konstanten aus GameEngine.php ab (Migration 009,
 * Tabelle game_config) - über das Admin-Panel zur Laufzeit änderbar, ohne Code-Deploy. Pro
 * Request wird höchstens einmal die ganze Tabelle geladen (statisches Cache-Array, lebt nur
 * innerhalb des aktuellen Requests - der eingebaute PHP-Server lädt jeden Request neu).
 *
 * $default greift nur, falls eine Zeile fehlt (z.B. nach einem Reset der Dev-DB ohne erneutes
 * Migrieren) - im Normalbetrieb kommt IMMER der DB-Wert zum Einsatz, damit eine Admin-Änderung
 * tatsächlich wirkt.
 */
final class GameConfig
{
    private static ?array $cache = null;

    private static function loadAll(PDO $pdo): array
    {
        if (self::$cache === null) {
            $stmt = $pdo->query('SELECT config_key, value FROM game_config');
            self::$cache = [];
            foreach ($stmt->fetchAll() as $row) {
                self::$cache[$row['config_key']] = (float) $row['value'];
            }
        }

        return self::$cache;
    }

    public static function get(PDO $pdo, string $key, float $default): float
    {
        $all = self::loadAll($pdo);

        return $all[$key] ?? $default;
    }

    public static function listAll(PDO $pdo): array
    {
        $stmt = $pdo->query('SELECT * FROM game_config ORDER BY category ASC, config_key ASC');

        return array_map(fn ($row) => [
            'key' => $row['config_key'],
            'label' => $row['label'],
            'value' => (float) $row['value'],
            'category' => $row['category'],
            'description' => $row['description'],
        ], $stmt->fetchAll());
    }

    public static function update(PDO $pdo, string $key, float $value): void
    {
        // rowCount() nach UPDATE ist kein zuverlässiger Existenz-Check - ist der neue Wert
        // zufällig identisch mit dem alten, meldet MySQL 0 betroffene Zeilen, obwohl der Key
        // existiert (siehe gleiche Lektion in Admin.php::rowExists()). Existenz separat prüfen.
        $existsStmt = $pdo->prepare('SELECT 1 FROM game_config WHERE config_key = ?');
        $existsStmt->execute([$key]);
        if ($existsStmt->fetch() === false) {
            Response::error('Unbekannter Config-Key', 404);
        }

        $pdo->prepare('UPDATE game_config SET value = ? WHERE config_key = ?')->execute([(string) $value, $key]);

        self::$cache = null;
    }
}
