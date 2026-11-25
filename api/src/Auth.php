<?php

declare(strict_types=1);

final class Auth
{
    private const USERNAME_MIN_LENGTH = 3;
    private const USERNAME_MAX_LENGTH = 20;

    public static function generateToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Registrierung legt nur den Spieler + Token an, noch KEINEN Verein - der Spieler entscheidet
     * danach separat, ob er einen Verein gründet oder sich bei einem bestehenden bewirbt (siehe
     * GameEngine::foundClub/applyToClub).
     */
    public static function register(PDO $pdo, string $deviceId, string $username, string $gender): array
    {
        $deviceId = trim($deviceId);
        $username = trim($username);

        if ($deviceId === '' || strlen($deviceId) > 64) {
            Response::error('Ungültige Geräte-ID', 422);
        }
        if (strlen($username) < self::USERNAME_MIN_LENGTH || strlen($username) > self::USERNAME_MAX_LENGTH) {
            Response::error('Name muss ' . self::USERNAME_MIN_LENGTH . '-' . self::USERNAME_MAX_LENGTH . ' Zeichen lang sein', 422);
        }
        if (!preg_match('/^[\p{L}\p{N} _-]+$/u', $username)) {
            Response::error('Name enthält ungültige Zeichen', 422);
        }
        if (!in_array($gender, ['maennlich', 'weiblich'], true)) {
            Response::error('Bitte männlich oder weiblich wählen', 422);
        }

        $pdo->beginTransaction();

        try {
            // Eine bereits bekannte device_id wird NIE einfach mit neuem Token übernommen -
            // device_id liegt im selben localStorage wie der Token, es gibt keinen legitimen Fall,
            // in dem der Token weg, die device_id aber noch da ist (Account-Übernahme-Schutz,
            // gleiche Lektion wie bei Starforge).
            $existing = $pdo->prepare('SELECT 1 FROM players WHERE device_id = ?');
            $existing->execute([$deviceId]);
            if ($existing->fetch() !== false) {
                $pdo->rollBack();
                Response::error('Diese Geräte-ID ist bereits registriert', 409);
            }

            $playerStmt = $pdo->prepare('INSERT INTO players (device_id, username, gender) VALUES (?, ?, ?)');
            try {
                $playerStmt->execute([$deviceId, $username, $gender]);
            } catch (PDOException $e) {
                if ((int) $e->getCode() === 23000 || str_contains($e->getMessage(), '1062')) {
                    $pdo->rollBack();
                    Response::error('Name bereits vergeben', 409);
                }
                throw $e;
            }
            $playerId = (int) $pdo->lastInsertId();

            $token = self::generateToken();
            $pdo->prepare('INSERT INTO user_tokens (player_id, token_hash, device_label) VALUES (?, ?, ?)')
                ->execute([$playerId, self::hashToken($token), 'register']);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['token' => $token];
    }

    /** Resolves the player for the current request's Authorization: Bearer token, or rejects it. */
    public static function requirePlayer(PDO $pdo): array
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
            Response::error('Unauthorized', 401);
        }

        $tokenHash = self::hashToken($matches[1]);
        $stmt = $pdo->prepare(
            'SELECT p.* FROM players p
             JOIN user_tokens t ON t.player_id = p.id
             WHERE t.token_hash = ?'
        );
        $stmt->execute([$tokenHash]);
        $player = $stmt->fetch();

        if ($player === false) {
            Response::error('Unauthorized', 401);
        }

        return $player;
    }
}
