<?php

declare(strict_types=1);

/**
 * Eigene, von den Spieler-Tokens (siehe Auth.php) komplett getrennte Admin-Authentifizierung -
 * ein einziges Passwort aus config.php, kein eigener Admin-Account nötig (solo Projekt).
 * Gleiches Token-Muster wie bei Spielern (zufälliger Token, nur der Hash landet in der DB).
 */
final class AdminAuth
{
    private static function adminPassword(): string
    {
        static $config = null;
        if ($config === null) {
            $config = require __DIR__ . '/../config/config.php';
        }

        return (string) $config['app']['admin_password'];
    }

    public static function login(PDO $pdo, string $password): array
    {
        // hash_equals statt === - verhindert Timing-Angriffe auf den String-Vergleich (geringes
        // Risiko hier, aber kostet nichts).
        if (!hash_equals(self::adminPassword(), $password)) {
            Response::error('Falsches Passwort', 401);
        }

        $token = Auth::generateToken();
        $pdo->prepare('INSERT INTO admin_tokens (token_hash) VALUES (?)')->execute([Auth::hashToken($token)]);

        return ['token' => $token];
    }

    /** Wirft 401, wenn kein gültiges Admin-Token mitgeschickt wurde. */
    public static function requireAdmin(PDO $pdo): void
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
            Response::error('Unauthorized', 401);
        }

        $stmt = $pdo->prepare('SELECT 1 FROM admin_tokens WHERE token_hash = ?');
        $stmt->execute([Auth::hashToken($matches[1])]);

        if ($stmt->fetch() === false) {
            Response::error('Unauthorized', 401);
        }
    }
}
