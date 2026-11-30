<?php

declare(strict_types=1);

/**
 * Admin-Panel-Logik (Spieler/Vereine/Ausrüstungskatalog verwalten) - bewusst getrennt von
 * GameEngine.php, das für die eigentliche Spiellogik zuständig bleibt. Zugriff ist über
 * AdminAuth::requireAdmin() gesichert, wird hier NICHT noch einmal geprüft (passiert einmal
 * zentral im Router, siehe index.php).
 */
final class Admin
{
    private const PLAYER_RESOURCE_FIELDS = ['holz', 'fell', 'metall', 'pigment'];
    private const CLUB_RESOURCE_FIELDS = ['holz', 'fell', 'metall', 'pigment', 'credits', 'reputation'];

    /**
     * rowCount() nach einem UPDATE ist KEIN zuverlässiger "existiert nicht"-Indikator - ist der
     * neue Wert zufällig identisch mit dem alten, meldet MySQL per Default 0 betroffene Zeilen,
     * obwohl die Zeile existiert (selbst beim Testen gefunden: ein Admin-Test schlug fehl, weil
     * ein vorheriger Lauf den Zielwert bereits gesetzt hatte). Existenz deshalb separat prüfen.
     */
    private static function rowExists(PDO $pdo, string $table, string $idColumn, int $id): bool
    {
        $stmt = $pdo->prepare("SELECT 1 FROM {$table} WHERE {$idColumn} = ?");
        $stmt->execute([$id]);

        return $stmt->fetch() !== false;
    }

    public static function listPlayers(PDO $pdo): array
    {
        $stmt = $pdo->query(
            "SELECT p.id, p.username, p.gender, p.holz, p.fell, p.metall, p.pigment, p.created_at,
                    c1.name AS own_club_name, c2.name AS member_club_name
             FROM players p
             LEFT JOIN clubs c1 ON c1.obmann_player_id = p.id
             LEFT JOIN club_members cm ON cm.player_id = p.id
             LEFT JOIN clubs c2 ON c2.id = cm.club_id
             ORDER BY p.id ASC"
        );

        return ['players' => array_map(fn ($p) => [
            'id' => (int) $p['id'],
            'username' => $p['username'],
            'gender' => $p['gender'],
            'holz' => (int) $p['holz'],
            'fell' => (int) $p['fell'],
            'metall' => (int) $p['metall'],
            'pigment' => (int) $p['pigment'],
            'club' => $p['own_club_name'] ?? $p['member_club_name'],
            'createdAt' => $p['created_at'],
        ], $stmt->fetchAll())];
    }

    public static function updatePlayerResources(PDO $pdo, int $playerId, array $resources): array
    {
        $sets = [];
        $values = [];
        foreach (self::PLAYER_RESOURCE_FIELDS as $field) {
            if (array_key_exists($field, $resources)) {
                $sets[] = "{$field} = ?";
                $values[] = max(0, (int) $resources[$field]);
            }
        }
        if ($sets === []) {
            Response::error('Keine Felder zum Aktualisieren übergeben', 422);
        }
        if (!self::rowExists($pdo, 'players', 'id', $playerId)) {
            Response::error('Spieler nicht gefunden', 404);
        }
        $values[] = $playerId;

        $pdo->prepare('UPDATE players SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($values);

        return ['status' => 'ok'];
    }

    /**
     * Löscht einen Spieler komplett (Tokens/Vereinsmitgliedschaft/Ausrüstung/etc. hängen per FK
     * ON DELETE CASCADE dran - gleiches Muster wie beim Testaufräumen in tests.php). Kein
     * Soft-Delete, bewusst einfach gehalten - für Test-/Spam-Accounts gedacht, nicht für echte
     * Spieler-Moderation mit Nachvollziehbarkeit.
     */
    public static function deletePlayer(PDO $pdo, int $playerId): array
    {
        $stmt = $pdo->prepare('DELETE FROM players WHERE id = ?');
        $stmt->execute([$playerId]);

        if ($stmt->rowCount() === 0) {
            Response::error('Spieler nicht gefunden', 404);
        }

        return ['status' => 'ok'];
    }

    public static function listClubs(PDO $pdo): array
    {
        $stmt = $pdo->query(
            "SELECT c.*, p.username AS obmann_username, COUNT(cm.id) AS member_count
             FROM clubs c
             JOIN players p ON p.id = c.obmann_player_id
             LEFT JOIN club_members cm ON cm.club_id = c.id
             GROUP BY c.id ORDER BY c.id ASC"
        );

        return ['clubs' => array_map(fn ($c) => [
            'id' => (int) $c['id'],
            'name' => $c['name'],
            'obmannUsername' => $c['obmann_username'],
            'level' => (int) $c['level'],
            'memberCount' => (int) $c['member_count'],
            'holz' => (int) $c['holz'],
            'fell' => (int) $c['fell'],
            'metall' => (int) $c['metall'],
            'pigment' => (int) $c['pigment'],
            'credits' => (int) $c['credits'],
            'reputation' => (int) $c['reputation'],
        ], $stmt->fetchAll())];
    }

    public static function updateClubResources(PDO $pdo, int $clubId, array $fields): array
    {
        $sets = [];
        $values = [];
        foreach (self::CLUB_RESOURCE_FIELDS as $field) {
            if (array_key_exists($field, $fields)) {
                $sets[] = "{$field} = ?";
                $values[] = max(0, (int) $fields[$field]);
            }
        }
        if ($sets === []) {
            Response::error('Keine Felder zum Aktualisieren übergeben', 422);
        }
        if (!self::rowExists($pdo, 'clubs', 'id', $clubId)) {
            Response::error('Verein nicht gefunden', 404);
        }
        $values[] = $clubId;

        $pdo->prepare('UPDATE clubs SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($values);

        return ['status' => 'ok'];
    }

    public static function listEquipmentCatalog(PDO $pdo): array
    {
        $stmt = $pdo->query(
            'SELECT el.*, et.name AS equipment_name, et.type AS equipment_kind
             FROM equipment_levels el JOIN equipment_types et ON et.id = el.equipment_type_id
             ORDER BY et.id ASC, el.quality_level ASC'
        );

        return ['equipmentCatalog' => array_map(fn ($e) => [
            'levelId' => (int) $e['id'],
            'name' => $e['equipment_name'],
            'kind' => $e['equipment_kind'],
            'qualityLevel' => (int) $e['quality_level'],
            'costHolz' => (int) $e['cost_holz'],
            'costFell' => (int) $e['cost_fell'],
            'costMetall' => (int) $e['cost_metall'],
            'costPigment' => (int) $e['cost_pigment'],
            'craftSeconds' => (int) $e['craft_seconds'],
            'performanceValue' => (int) $e['performance_value'],
        ], $stmt->fetchAll())];
    }

    public static function updateEquipmentLevel(PDO $pdo, int $levelId, array $fields): array
    {
        $fieldMap = [
            'costHolz' => 'cost_holz',
            'costFell' => 'cost_fell',
            'costMetall' => 'cost_metall',
            'costPigment' => 'cost_pigment',
            'craftSeconds' => 'craft_seconds',
            'performanceValue' => 'performance_value',
        ];

        $sets = [];
        $values = [];
        foreach ($fieldMap as $jsonKey => $column) {
            if (array_key_exists($jsonKey, $fields)) {
                $sets[] = "{$column} = ?";
                $values[] = max(0, (int) $fields[$jsonKey]);
            }
        }
        if ($sets === []) {
            Response::error('Keine Felder zum Aktualisieren übergeben', 422);
        }
        if (!self::rowExists($pdo, 'equipment_levels', 'id', $levelId)) {
            Response::error('Ausrüstungsstufe nicht gefunden', 404);
        }
        $values[] = $levelId;

        $pdo->prepare('UPDATE equipment_levels SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($values);

        return ['status' => 'ok'];
    }

    // --- Ankündigungen (werden allen Spielern über /api/state angezeigt) --------------------

    private const ANNOUNCEMENT_TITLE_MAX_LENGTH = 120;
    private const ANNOUNCEMENT_BODY_MAX_LENGTH = 2000;

    public static function listAnnouncements(PDO $pdo): array
    {
        $stmt = $pdo->query('SELECT * FROM announcements ORDER BY id DESC');

        return ['announcements' => array_map(fn ($a) => [
            'id' => (int) $a['id'],
            'title' => $a['title'],
            'body' => $a['body'],
            'createdAt' => $a['created_at'],
        ], $stmt->fetchAll())];
    }

    public static function createAnnouncement(PDO $pdo, string $title, string $body): array
    {
        $title = trim($title);
        $body = trim($body);
        if ($title === '' || mb_strlen($title) > self::ANNOUNCEMENT_TITLE_MAX_LENGTH) {
            Response::error('Titel ist leer oder zu lang (max. ' . self::ANNOUNCEMENT_TITLE_MAX_LENGTH . ' Zeichen)', 422);
        }
        if ($body === '' || mb_strlen($body) > self::ANNOUNCEMENT_BODY_MAX_LENGTH) {
            Response::error('Text ist leer oder zu lang (max. ' . self::ANNOUNCEMENT_BODY_MAX_LENGTH . ' Zeichen)', 422);
        }

        $pdo->prepare('INSERT INTO announcements (title, body) VALUES (?, ?)')->execute([$title, $body]);

        return ['status' => 'ok'];
    }

    public static function deleteAnnouncement(PDO $pdo, int $id): array
    {
        $stmt = $pdo->prepare('DELETE FROM announcements WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            Response::error('Ankündigung nicht gefunden', 404);
        }

        return ['status' => 'ok'];
    }

    // --- Veranstaltungen (Buchungs-Slots mit Rahmenbedingungen, die Vereine erfüllen müssen) -----

    private const EVENT_NAME_MAX_LENGTH = 80;

    public static function listEvents(PDO $pdo): array
    {
        $stmt = $pdo->query(
            "SELECT e.*, COUNT(ea.id) AS application_count
             FROM events e LEFT JOIN event_applications ea ON ea.event_id = e.id
             GROUP BY e.id ORDER BY e.slot_at DESC"
        );

        return ['events' => array_map(fn ($e) => [
            'id' => (int) $e['id'],
            'name' => $e['name'],
            'tier' => (int) $e['tier'],
            'slotAt' => $e['slot_at'],
            'applicationDeadline' => $e['application_deadline'],
            'minMembers' => (int) $e['min_members'],
            'minEquipmentQuality' => (int) $e['min_equipment_quality'],
            'maxWinners' => (int) $e['max_winners'],
            'rewardCredits' => (int) $e['reward_credits'],
            'rewardReputation' => (int) $e['reward_reputation'],
            'rewardHolz' => (int) $e['reward_holz'],
            'rewardFell' => (int) $e['reward_fell'],
            'rewardMetall' => (int) $e['reward_metall'],
            'rewardPigment' => (int) $e['reward_pigment'],
            'resolved' => (bool) $e['resolved'],
            'applicationCount' => (int) $e['application_count'],
        ], $stmt->fetchAll())];
    }

    /** @param array $f erwartet slotAt/applicationDeadline als UTC-ISO-Strings (siehe admin.js) */
    public static function createEvent(PDO $pdo, array $f): array
    {
        $name = trim((string) ($f['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > self::EVENT_NAME_MAX_LENGTH) {
            Response::error('Name ist leer oder zu lang (max. ' . self::EVENT_NAME_MAX_LENGTH . ' Zeichen)', 422);
        }

        $tier = (int) ($f['tier'] ?? 1);
        if ($tier < 1 || $tier > 3) {
            Response::error('Stufe muss zwischen 1 und 3 liegen', 422);
        }

        try {
            $slotAt = new DateTimeImmutable((string) ($f['slotAt'] ?? ''));
            $deadline = new DateTimeImmutable((string) ($f['applicationDeadline'] ?? ''));
        } catch (Throwable $e) {
            Response::error('Ungültiges Datum/Uhrzeit', 422);
        }
        if ($deadline >= $slotAt) {
            Response::error('Bewerbungsfrist muss vor dem Auftrittstermin liegen', 422);
        }
        if ($deadline <= new DateTimeImmutable('now')) {
            Response::error('Bewerbungsfrist muss in der Zukunft liegen', 422);
        }

        $minMembers = max(0, (int) ($f['minMembers'] ?? 0));
        $minEquipmentQuality = max(0, min(3, (int) ($f['minEquipmentQuality'] ?? 0)));
        $maxWinners = max(1, (int) ($f['maxWinners'] ?? 1));
        $rewardCredits = max(0, (int) ($f['rewardCredits'] ?? 0));
        $rewardReputation = max(0, (int) ($f['rewardReputation'] ?? 0));
        $rewardHolz = max(0, (int) ($f['rewardHolz'] ?? 0));
        $rewardFell = max(0, (int) ($f['rewardFell'] ?? 0));
        $rewardMetall = max(0, (int) ($f['rewardMetall'] ?? 0));
        $rewardPigment = max(0, (int) ($f['rewardPigment'] ?? 0));

        $pdo->prepare(
            'INSERT INTO events (name, tier, slot_at, application_deadline, min_members, min_equipment_quality,
             max_winners, reward_credits, reward_reputation, reward_holz, reward_fell, reward_metall, reward_pigment)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $name, $tier, $slotAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            $deadline->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            $minMembers, $minEquipmentQuality, $maxWinners,
            $rewardCredits, $rewardReputation, $rewardHolz, $rewardFell, $rewardMetall, $rewardPigment,
        ]);

        return ['status' => 'ok'];
    }

    public static function deleteEvent(PDO $pdo, int $id): array
    {
        $stmt = $pdo->prepare('DELETE FROM events WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            Response::error('Veranstaltung nicht gefunden', 404);
        }

        return ['status' => 'ok'];
    }
}
