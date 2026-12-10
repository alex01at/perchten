<?php

declare(strict_types=1);

final class GameEngine
{
    // Flache Grundproduktion, UNABHÄNGIG von Werkstatt-Level - gleiche Lektion wie bei
    // Starforge/Vector Trek: ohne das könnte ein Verein softlocken, wenn die Startmaterialien
    // nicht reichen und nichts von selbst nachwächst.
    private const BASE_HOLZ_PER_HOUR = 20;
    private const BASE_FELL_PER_HOUR = 10;
    private const BASE_METALL_PER_HOUR = 8;
    private const BASE_PIGMENT_PER_HOUR = 5;

    // Platzhalter-Formel, noch nicht balanciert: wie viele performende Mitglieder ein Verein
    // je Level tragen darf.
    private const MEMBER_CAP_BASE = 2;
    private const MEMBER_CAP_PER_LEVEL = 2;

    private const TRAINING_SECONDS_PER_LEVEL = 1800;
    private const TRAINING_CREDITS_PER_LEVEL = 50;

    // Zirbenholz-spalten-Minispiel: 3 Schläge pro Runde, Trefferzone wird serverseitig aus der
    // seit Rundenstart verstrichenen Zeit berechnet (Sinus-Pendel, 0=ganz links, 100=ganz
    // rechts) - der Client bekommt den Rundenstart zum Nachanimieren, aber NIE Einfluss auf
    // die tatsächliche Wertung.
    private const CHOP_PERIOD_SECONDS = 1.6;
    // Das "perfekt"-Fenster ist nur ~50ms breit (siehe chopZone()) - auf einem echten Handy über
    // WLAN liegen allein schon 100-300ms Netzwerk-Laufzeit zwischen Antippen und Server-Antwort,
    // ohne Kompensation wäre der Treffer praktisch reiner Zufall statt Geschicklichkeit (von
    // einem Tester so gemeldet). Der Client meldet deshalb seine EIGENE, lokal beim Antippen
    // gemessene verstrichene Zeit mit - der Server vertraut ihr aber nur innerhalb dieser
    // Toleranz um seine eigene (an der Ankunftszeit gemessene) verstrichene Zeit, alles darüber
    // hinaus wird auf den Rand der Toleranz gekappt (verhindert, dass ein manipulierter Client
    // sich einfach "immer perfekt" meldet).
    private const CHOP_LATENCY_COMPENSATION_MAX_SECONDS = 0.35;
    private const CHOP_SWINGS_PER_ROUND = 3;
    private const CHOP_PERFECT_HALF_WIDTH = 5.0;   // Grün: 45-55
    private const CHOP_GOOD_HALF_WIDTH = 45.0;     // Gelb: 5-45 / 55-95, Rest (Rand) = Rot
    private const CHOP_PERFECT_REWARD = 5;
    private const CHOP_GOOD_REWARD = 2;
    private const CHOP_ROUND_COOLDOWN_SECONDS = 15;

    // "Fell striegeln"-Minispiel: 15s Wisch-Runde, 7 Schmutz-Flecken. Anders als beim Hacken gibt
    // es keine deterministische Formel, aus der sich die Trefferzone server-seitig nachrechnen
    // ließe (freie Wisch-Bewegung über die Zeit) - der Server erzwingt deshalb nur Rundenfenster
    // + Cooldown + Höchstbelohnung, vertraut aber der vom Client gemeldeten Anzahl gesäuberter
    // Flecken (dokumentierte Einschränkung, siehe Projekt-Memory, bewusst in Kauf genommen wie
    // beim ursprünglichen Minispiel-Konzept, das ohnehin nur lokalen Fortschritt kannte).
    private const FELL_ROUND_DURATION_SECONDS = 15;
    private const FELL_ROUND_GRACE_SECONDS = 5;
    private const FELL_ROUND_COOLDOWN_SECONDS = 20;
    private const FELL_SPOTS_PER_ROUND = 7;
    private const FELL_PER_SPOT_REWARD = 3;
    private const FELL_BONUS_PERCENT = 20;

    // "In der Schmiede"-Minispiel: Hitze fällt kontinuierlich (feste Rate/Sekunde), Blasebalg
    // erhöht sie um einen festen Betrag, Hammerschlag wertet die AKTUELLE Hitze aus - alles aus
    // gespeichertem Hitzewert + verstrichener Server-Zeit exakt nachrechenbar (wie beim
    // Hack-Minispiel), keine Client-Vertrauensfrage wie beim Fell-striegeln.
    private const FORGE_ROUND_SECONDS = 20;
    private const FORGE_ROUND_COOLDOWN_SECONDS = 20;
    private const FORGE_DECAY_PER_SECOND = 5.0;
    private const FORGE_BELLOWS_BOOST = 10.0;
    private const FORGE_OPTIMAL_MIN = 60.0;
    private const FORGE_OPTIMAL_MAX = 90.0;
    private const FORGE_COLD_THRESHOLD = 40.0;
    private const FORGE_OVERHEAT_THRESHOLD = 95.0;
    private const FORGE_HIT_REWARD_GOOD = 3;
    private const FORGE_HIT_REWARD_OK = 1;
    private const FORGE_TARGET_METALL = 30;

    // "Farben-Merkspiel"-Minispiel: Server generiert die komplette Zufallsfolge beim Start und
    // speichert sie - voll serverautoritativ, jeder Tipp wird exakt gegen die gespeicherte Folge
    // geprüft. Die Folge wird dem Client beim Start vollständig mitgegeben (er muss sie ja
    // ohnehin vorspielen/animieren) - das ist bewusst kein Geheimnis vor dem Spieler, nur die
    // tatsächliche Wertung (Tipp-Validierung + Belohnung) läuft ausschließlich über den Server.
    private const COLORMATCH_ROUNDS = 5;
    private const COLORMATCH_COLOR_COUNT = 4;
    private const COLORMATCH_REWARD_BASE = 2;
    private const COLORMATCH_REWARD_STEP = 1;
    private const COLORMATCH_CONSOLATION_MIN = 5;
    private const COLORMATCH_ROUND_COOLDOWN_SECONDS = 20;

    // Tägliche Quests: Pool ist bewusst im Code fixiert (wie die Minispiel-Konstanten oben),
    // kein Admin-UI dafür nötig. "chat" braucht eine Vereinsmitgliedschaft, der Rest geht auch
    // ohne Verein. quest_date ist ein echter UTC-Kalendertag, UNABHÄNGIG von gameSpeed() - ein
    // Tageswechsel soll sich wie ein echter Tag anfühlen, nicht wie beschleunigte Spielzeit.
    private const DAILY_QUEST_POOL = [
        'chop'       => ['target' => 3, 'label' => 'Holz hacken',        'requiresClub' => false],
        'fell'       => ['target' => 2, 'label' => 'Fell striegeln',     'requiresClub' => false],
        'forge'      => ['target' => 2, 'label' => 'Schmieden',          'requiresClub' => false],
        'colormatch' => ['target' => 2, 'label' => 'Farben merken',      'requiresClub' => false],
        'chat'       => ['target' => 1, 'label' => 'Im Chat schreiben',  'requiresClub' => true],
    ];
    private const DAILY_QUEST_COUNT = 3;
    private const DAILY_QUEST_REWARD_PER_RESOURCE = 5;
    private const DAILY_QUEST_STREAK_BASE = 10;
    private const DAILY_QUEST_STREAK_STEP = 5;
    private const DAILY_QUEST_STREAK_CAP_DAYS = 7;

    private static function gameSpeed(): float
    {
        static $config = null;
        if ($config === null) {
            $config = require __DIR__ . '/../config/config.php';
        }

        return (float) $config['app']['game_speed'];
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private static function toEpoch(?string $mysqlDatetime): ?int
    {
        if ($mysqlDatetime === null) {
            return null;
        }

        return (new DateTimeImmutable($mysqlDatetime, new DateTimeZone('UTC')))->getTimestamp();
    }

    private static function memberCap(PDO $pdo, int $clubLevel): int
    {
        $base = GameConfig::get($pdo, 'MEMBER_CAP_BASE', self::MEMBER_CAP_BASE);
        $perLevel = GameConfig::get($pdo, 'MEMBER_CAP_PER_LEVEL', self::MEMBER_CAP_PER_LEVEL);

        return (int) ($base + $clubLevel * $perLevel);
    }

    // --- Zugehörigkeit ---------------------------------------------------

    private static function findClubAsObmann(PDO $pdo, int $playerId): array|false
    {
        $stmt = $pdo->prepare('SELECT * FROM clubs WHERE obmann_player_id = ?');
        $stmt->execute([$playerId]);

        return $stmt->fetch();
    }

    private static function findMembership(PDO $pdo, int $playerId): array|false
    {
        $stmt = $pdo->prepare('SELECT * FROM club_members WHERE player_id = ?');
        $stmt->execute([$playerId]);

        return $stmt->fetch();
    }

    /** Sperrt den eigenen Verein FOR UPDATE und lehnt ab, wenn der Spieler nicht Obmann ist. */
    private static function lockOwnClub(PDO $pdo, int $playerId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM clubs WHERE obmann_player_id = ? FOR UPDATE');
        $stmt->execute([$playerId]);
        $club = $stmt->fetch();

        if ($club === false) {
            Response::error('Kein eigener Verein', 403);
        }

        return $club;
    }

    /**
     * Sperrt den eigenen Verein FOR UPDATE und lehnt ab, wenn der Spieler weder Obmann noch
     * Kassier ist - für die Aktionen, die laut Scope auch der Kassier ausführen darf
     * (Bewerbungen, Ausrüstung/Inventar). Andere Admin-Aktionen (Banner, Training, Events,
     * Verbrauchsgüter) bleiben bei lockOwnClub() (obmann-only).
     */
    private static function lockOwnClubAsAdmin(PDO $pdo, int $playerId): array
    {
        $clubId = self::findPlayerClubId($pdo, $playerId);
        if ($clubId === null) {
            Response::error('Kein eigener Verein', 403);
        }

        $stmt = $pdo->prepare('SELECT * FROM clubs WHERE id = ? FOR UPDATE');
        $stmt->execute([$clubId]);
        $club = $stmt->fetch();

        if ((int) $club['obmann_player_id'] !== $playerId) {
            $membership = self::findMembership($pdo, $playerId);
            if ($membership === false || $membership['permission'] !== 'kassier') {
                Response::error('Keine Berechtigung', 403);
            }
        }

        return $club;
    }

    // --- Ressourcen-Tick + fällige Warteschlangen -------------------------

    /**
     * Lazy-Vorlauf: Grundproduktion seit last_tick_at gutschreiben, dann fällige Werkstatt- und
     * Trainingsaufträge abschließen. Wird vor JEDER Lese-/Schreibaktion auf einen Verein
     * aufgerufen, damit state() nie veraltete Werte zeigt (gleiche Lektion wie bei Starforge).
     */
    private static function advanceClub(PDO $pdo, array $club): array
    {
        $elapsedSeconds = self::now()->getTimestamp() - self::toEpoch($club['last_tick_at']);
        if ($elapsedSeconds > 0) {
            $speed = self::gameSpeed();
            $holzPerHour = GameConfig::get($pdo, 'BASE_HOLZ_PER_HOUR', self::BASE_HOLZ_PER_HOUR);
            $fellPerHour = GameConfig::get($pdo, 'BASE_FELL_PER_HOUR', self::BASE_FELL_PER_HOUR);
            $metallPerHour = GameConfig::get($pdo, 'BASE_METALL_PER_HOUR', self::BASE_METALL_PER_HOUR);
            $pigmentPerHour = GameConfig::get($pdo, 'BASE_PIGMENT_PER_HOUR', self::BASE_PIGMENT_PER_HOUR);
            $holz = (int) floor($elapsedSeconds * $speed * $holzPerHour / 3600);
            $fell = (int) floor($elapsedSeconds * $speed * $fellPerHour / 3600);
            $metall = (int) floor($elapsedSeconds * $speed * $metallPerHour / 3600);
            $pigment = (int) floor($elapsedSeconds * $speed * $pigmentPerHour / 3600);

            $pdo->prepare(
                'UPDATE clubs SET holz = holz + ?, fell = fell + ?, metall = metall + ?, pigment = pigment + ?,
                 last_tick_at = UTC_TIMESTAMP() WHERE id = ?'
            )->execute([$holz, $fell, $metall, $pigment, $club['id']]);
        }

        self::settleDueWorkshopOrders($pdo, (int) $club['id']);
        self::settleDueTraining($pdo, (int) $club['id']);

        $stmt = $pdo->prepare('SELECT * FROM clubs WHERE id = ?');
        $stmt->execute([$club['id']]);

        return $stmt->fetch();
    }

    private static function settleDueWorkshopOrders(PDO $pdo, int $clubId): void
    {
        $stmt = $pdo->prepare(
            'SELECT * FROM workshop_queue WHERE club_id = ? AND finishes_at <= UTC_TIMESTAMP() ORDER BY finishes_at ASC'
        );
        $stmt->execute([$clubId]);

        foreach ($stmt->fetchAll() as $order) {
            for ($i = 0; $i < (int) $order['quantity']; $i++) {
                $pdo->prepare(
                    'INSERT INTO club_equipment (club_id, equipment_type_id, quality_level) VALUES (?, ?, ?)'
                )->execute([$clubId, $order['equipment_type_id'], $order['quality_level']]);
            }
            $pdo->prepare('DELETE FROM workshop_queue WHERE id = ?')->execute([$order['id']]);
        }
    }

    private static function settleDueTraining(PDO $pdo, int $clubId): void
    {
        $stmt = $pdo->prepare(
            'SELECT * FROM training_queue WHERE club_id = ? AND finishes_at <= UTC_TIMESTAMP()'
        );
        $stmt->execute([$clubId]);

        foreach ($stmt->fetchAll() as $job) {
            $pdo->prepare("UPDATE club_members SET level = ?, status = 'available' WHERE id = ?")
                ->execute([$job['target_level'], $job['member_id']]);
            $pdo->prepare('DELETE FROM training_queue WHERE id = ?')->execute([$job['id']]);
        }
    }

    // --- Vorstufe: eigenes Sammeln/Basteln vor dem Vereinsleben -----------

    /** Lehnt ab, wenn der Spieler bereits einem Verein angehört - danach übernimmt die Werkstatt. */
    private static function assertNoClubYet(PDO $pdo, int $playerId): void
    {
        if (self::findClubAsObmann($pdo, $playerId) !== false || self::findMembership($pdo, $playerId) !== false) {
            Response::error('Du hast bereits einen Verein - nutze dessen Werkstatt', 409);
        }
    }

    /** Verein-ID, wenn der Spieler Obmann ODER Mitglied ist - sonst null (noch kein Verein). */
    private static function findPlayerClubId(PDO $pdo, int $playerId): ?int
    {
        $club = self::findClubAsObmann($pdo, $playerId);
        if ($club !== false) {
            return (int) $club['id'];
        }

        $membership = self::findMembership($pdo, $playerId);

        return $membership !== false ? (int) $membership['club_id'] : null;
    }

    // --- Vereinschat (Polling statt WebSocket, passt zur restlichen REST-Architektur) --------

    private const CLUB_CHAT_PAGE_SIZE = 50;
    private const CLUB_CHAT_BODY_MAX_LENGTH = 500;

    public static function sendClubChatMessage(PDO $pdo, int $playerId, string $body): array
    {
        $clubId = self::findPlayerClubId($pdo, $playerId);
        if ($clubId === null) {
            Response::error('Du bist in keinem Verein', 403);
        }

        $body = trim($body);
        if ($body === '' || mb_strlen($body) > self::CLUB_CHAT_BODY_MAX_LENGTH) {
            Response::error('Nachricht ist leer oder zu lang (max. ' . self::CLUB_CHAT_BODY_MAX_LENGTH . ' Zeichen)', 422);
        }

        $pdo->prepare('INSERT INTO club_chat_messages (club_id, player_id, body) VALUES (?, ?, ?)')
            ->execute([$clubId, $playerId, $body]);
        self::progressDailyQuest($pdo, $playerId, 'chat');

        return ['status' => 'ok'];
    }

    /** @param int $afterId nur Nachrichten mit höherer ID (fürs Nachladen beim Polling) */
    public static function listClubChatMessages(PDO $pdo, int $playerId, int $afterId): array
    {
        $clubId = self::findPlayerClubId($pdo, $playerId);
        if ($clubId === null) {
            Response::error('Du bist in keinem Verein', 403);
        }

        $stmt = $pdo->prepare(
            'SELECT m.id, m.player_id, p.username, m.body, m.created_at FROM club_chat_messages m
             JOIN players p ON p.id = m.player_id
             WHERE m.club_id = ? AND m.id > ?
             ORDER BY m.id ASC
             LIMIT ' . self::CLUB_CHAT_PAGE_SIZE
        );
        $stmt->execute([$clubId, $afterId]);

        return ['messages' => array_map(fn ($m) => [
            'id' => (int) $m['id'],
            'playerId' => (int) $m['player_id'],
            'username' => $m['username'],
            'body' => $m['body'],
            'createdAt' => self::toEpoch($m['created_at']),
        ], $stmt->fetchAll())];
    }

    // --- Tägliche Quests -------------------------------------------------------------------

    /**
     * Liest die heutigen Quests des Spielers, generiert sie bei Bedarf neu (einmal pro
     * UTC-Kalendertag, nicht bei jedem Aufruf). $inClub steuert, ob der Pool die
     * vereinspflichtige Quest ("chat") enthalten darf.
     */
    private static function ensureDailyQuests(PDO $pdo, int $playerId, bool $inClub): array
    {
        $stmt = $pdo->prepare('SELECT * FROM player_daily_quests WHERE player_id = ? AND quest_date = UTC_DATE() ORDER BY id ASC');
        $stmt->execute([$playerId]);
        $rows = $stmt->fetchAll();

        if ($rows === []) {
            $eligibleKeys = array_keys(array_filter(
                self::DAILY_QUEST_POOL,
                fn (array $def) => $inClub || !$def['requiresClub']
            ));
            shuffle($eligibleKeys);
            $chosenKeys = array_slice($eligibleKeys, 0, self::DAILY_QUEST_COUNT);

            foreach ($chosenKeys as $key) {
                $pdo->prepare(
                    'INSERT INTO player_daily_quests (player_id, quest_date, quest_key, target) VALUES (?, UTC_DATE(), ?, ?)'
                )->execute([$playerId, $key, self::DAILY_QUEST_POOL[$key]['target']]);
            }

            $stmt->execute([$playerId]);
            $rows = $stmt->fetchAll();
        }

        return $rows;
    }

    /** Wird am Ende der jeweiligen Spieler-Aktion aufgerufen (siehe swingChop/finishFellRound/etc.). */
    private static function progressDailyQuest(PDO $pdo, int $playerId, string $questKey, int $amount = 1): void
    {
        $pdo->prepare(
            'UPDATE player_daily_quests SET progress = LEAST(target, progress + ?)
             WHERE player_id = ? AND quest_date = UTC_DATE() AND quest_key = ? AND completed = 0'
        )->execute([$amount, $playerId, $questKey]);

        $stmt = $pdo->prepare(
            'SELECT * FROM player_daily_quests WHERE player_id = ? AND quest_date = UTC_DATE() AND quest_key = ?'
        );
        $stmt->execute([$playerId, $questKey]);
        $row = $stmt->fetch();

        if ($row === false || (int) $row['completed'] === 1 || (int) $row['progress'] < (int) $row['target']) {
            return;
        }

        $pdo->prepare('UPDATE player_daily_quests SET completed = 1 WHERE id = ?')->execute([$row['id']]);
        foreach (['holz', 'fell', 'metall', 'pigment'] as $material) {
            self::creditResource($pdo, $playerId, $material, self::DAILY_QUEST_REWARD_PER_RESOURCE);
        }

        $countStmt = $pdo->prepare(
            'SELECT COUNT(*) AS total, SUM(completed) AS done FROM player_daily_quests WHERE player_id = ? AND quest_date = UTC_DATE()'
        );
        $countStmt->execute([$playerId]);
        $counts = $countStmt->fetch();

        if ((int) $counts['total'] > 0 && (int) $counts['total'] === (int) $counts['done']) {
            self::resolveDailyStreak($pdo, $playerId);
        }
    }

    /** Eskalierender Tagesabschluss-Bonus, wenn an einem Tag ALLE zugewiesenen Quests fertig wurden. */
    private static function resolveDailyStreak(PDO $pdo, int $playerId): void
    {
        $stmt = $pdo->prepare('SELECT quest_streak_current, quest_streak_last_date FROM players WHERE id = ? FOR UPDATE');
        $stmt->execute([$playerId]);
        $row = $stmt->fetch();

        $lastDateStmt = $pdo->query('SELECT UTC_DATE() AS today, UTC_DATE() - INTERVAL 1 DAY AS yesterday');
        $dates = $lastDateStmt->fetch();

        if ($row['quest_streak_last_date'] === $dates['today']) {
            return; // heute schon belohnt
        }

        $newStreak = $row['quest_streak_last_date'] === $dates['yesterday'] ? (int) $row['quest_streak_current'] + 1 : 1;
        $bonusDay = min($newStreak, self::DAILY_QUEST_STREAK_CAP_DAYS);
        $bonusPerResource = self::DAILY_QUEST_STREAK_BASE + ($bonusDay - 1) * self::DAILY_QUEST_STREAK_STEP;

        $pdo->prepare(
            'UPDATE players SET holz = holz + ?, fell = fell + ?, metall = metall + ?, pigment = pigment + ?,
             quest_streak_current = ?, quest_streak_last_date = UTC_DATE() WHERE id = ?'
        )->execute([$bonusPerResource, $bonusPerResource, $bonusPerResource, $bonusPerResource, $newStreak, $playerId]);
    }

    public static function dailyQuestsOverview(PDO $pdo, int $playerId, bool $inClub): array
    {
        $rows = self::ensureDailyQuests($pdo, $playerId, $inClub);

        $streakStmt = $pdo->prepare('SELECT quest_streak_current FROM players WHERE id = ?');
        $streakStmt->execute([$playerId]);
        $streak = (int) $streakStmt->fetchColumn();

        $items = array_map(fn ($r) => [
            'key' => $r['quest_key'],
            'label' => self::DAILY_QUEST_POOL[$r['quest_key']]['label'],
            'target' => (int) $r['target'],
            'progress' => (int) $r['progress'],
            'completed' => (bool) $r['completed'],
        ], $rows);

        return [
            'date' => self::now()->format('Y-m-d'),
            'streak' => $streak,
            'items' => $items,
            'allCompletedToday' => $items !== [] && !in_array(false, array_column($items, 'completed'), true),
        ];
    }

    // --- Admin-Ankündigungen --------------------------------------------------------------

    private const ANNOUNCEMENTS_LIMIT = 5;

    /** Neueste Ankündigungen für ALLE Spieler, unabhängig vom Vereinsstatus - Teil von state(). */
    private static function listActiveAnnouncements(PDO $pdo): array
    {
        $stmt = $pdo->prepare('SELECT * FROM announcements ORDER BY id DESC LIMIT ' . self::ANNOUNCEMENTS_LIMIT);
        $stmt->execute();

        return array_map(fn ($a) => [
            'id' => (int) $a['id'],
            'title' => $a['title'],
            'body' => $a['body'],
            'createdAt' => self::toEpoch($a['created_at']),
        ], $stmt->fetchAll());
    }

    /**
     * Schreibt eine Minispiel-/Sammel-Belohnung gut - in den eigenen Vorrat, solange der Spieler
     * noch keinen Verein hat, danach direkt in den gemeinsamen Rohstoff-Pool des Vereins (macht
     * die Minispiele zur aktiven Mitglieder-Beschäftigung neben der passiven Produktion, statt
     * nach dem Beitritt komplett zu sperren).
     */
    private static function creditResource(PDO $pdo, int $playerId, string $material, int $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        $clubId = self::findPlayerClubId($pdo, $playerId);
        if ($clubId !== null) {
            $pdo->prepare("UPDATE clubs SET {$material} = {$material} + ? WHERE id = ?")->execute([$amount, $clubId]);
        } else {
            $pdo->prepare("UPDATE players SET {$material} = {$material} + ? WHERE id = ?")->execute([$amount, $playerId]);
        }
    }

    private static function hasOwnMaskeAndFell(PDO $pdo, int $playerId): bool
    {
        $stmt = $pdo->prepare(
            "SELECT et.type FROM player_equipment pe
             JOIN equipment_types et ON et.id = pe.equipment_type_id
             WHERE pe.player_id = ?"
        );
        $stmt->execute([$playerId]);
        $types = $stmt->fetchAll(PDO::FETCH_COLUMN);

        return in_array('maske', $types, true) && in_array('fell', $types, true);
    }

    private static function hasCompletedSoloLauf(PDO $pdo, int $playerId): bool
    {
        $stmt = $pdo->prepare('SELECT completed_solo_lauf FROM players WHERE id = ?');
        $stmt->execute([$playerId]);

        return (bool) $stmt->fetchColumn();
    }

    private static function chopPosition(PDO $pdo, float $elapsedSeconds): float
    {
        $periodSeconds = GameConfig::get($pdo, 'CHOP_PERIOD_SECONDS', self::CHOP_PERIOD_SECONDS);

        return 50.0 + 50.0 * sin(2 * M_PI * $elapsedSeconds / $periodSeconds);
    }

    private static function chopZone(PDO $pdo, float $position): array
    {
        $dist = abs($position - 50.0);
        if ($dist <= GameConfig::get($pdo, 'CHOP_PERFECT_HALF_WIDTH', self::CHOP_PERFECT_HALF_WIDTH)) {
            return ['perfekt', (int) GameConfig::get($pdo, 'CHOP_PERFECT_REWARD', self::CHOP_PERFECT_REWARD)];
        }
        if ($dist <= GameConfig::get($pdo, 'CHOP_GOOD_HALF_WIDTH', self::CHOP_GOOD_HALF_WIDTH)) {
            return ['gut', (int) GameConfig::get($pdo, 'CHOP_GOOD_REWARD', self::CHOP_GOOD_REWARD)];
        }

        return ['verfehlt', 0];
    }

    public static function startChopRound(PDO $pdo, int $playerId): array
    {
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT * FROM players WHERE id = ? FOR UPDATE');
            $stmt->execute([$playerId]);
            $player = $stmt->fetch();

            // KEIN (int)-Cast hier - anders als bei den anderen Cooldowns (volle Sekunden) kann
            // diese Abklingzeit bei hohem game_speed unter 1s fallen und würde sonst auf 0
            // abgerundet und komplett wirkungslos werden (beim Testen selbst gefunden).
            $cooldown = GameConfig::get($pdo, 'CHOP_ROUND_COOLDOWN_SECONDS', self::CHOP_ROUND_COOLDOWN_SECONDS) / self::gameSpeed();
            if ($player['last_chop_round_at'] !== null) {
                $readyAt = self::toEpoch($player['last_chop_round_at']) + $cooldown;
                if (self::now()->getTimestamp() < $readyAt) {
                    $pdo->rollBack();
                    Response::error('Noch nicht bereit - warte noch ' . ($readyAt - self::now()->getTimestamp()) . 's', 429);
                }
            }

            $startedAt = microtime(true);
            $pdo->prepare(
                'UPDATE players SET chop_round_started_at = ?, chop_swings_used = 0, last_chop_round_at = UTC_TIMESTAMP() WHERE id = ?'
            )->execute([$startedAt, $playerId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'roundStartedAt' => $startedAt,
            'serverNow' => microtime(true),
            'periodSeconds' => GameConfig::get($pdo, 'CHOP_PERIOD_SECONDS', self::CHOP_PERIOD_SECONDS),
            'swingsTotal' => (int) GameConfig::get($pdo, 'CHOP_SWINGS_PER_ROUND', self::CHOP_SWINGS_PER_ROUND),
        ];
    }

    public static function swingChop(PDO $pdo, int $playerId, ?float $clientElapsedSeconds = null): array
    {
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT * FROM players WHERE id = ? FOR UPDATE');
            $stmt->execute([$playerId]);
            $player = $stmt->fetch();

            $swingsPerRound = (int) GameConfig::get($pdo, 'CHOP_SWINGS_PER_ROUND', self::CHOP_SWINGS_PER_ROUND);
            if ($player['chop_round_started_at'] === null || (int) $player['chop_swings_used'] >= $swingsPerRound) {
                $pdo->rollBack();
                Response::error('Keine aktive Runde - erst eine neue starten', 409);
            }

            $serverElapsed = microtime(true) - (float) $player['chop_round_started_at'];
            $elapsed = $serverElapsed;
            if ($clientElapsedSeconds !== null) {
                $diff = max(
                    -self::CHOP_LATENCY_COMPENSATION_MAX_SECONDS,
                    min(self::CHOP_LATENCY_COMPENSATION_MAX_SECONDS, $clientElapsedSeconds - $serverElapsed)
                );
                $elapsed = $serverElapsed + $diff;
            }
            $position = self::chopPosition($pdo, $elapsed);
            [$zone, $reward] = self::chopZone($pdo, $position);

            $swingsUsed = (int) $player['chop_swings_used'] + 1;
            $roundOver = $swingsUsed >= $swingsPerRound;

            $pdo->prepare(
                'UPDATE players SET chop_swings_used = ?, chop_round_started_at = ? WHERE id = ?'
            )->execute([$swingsUsed, $roundOver ? null : $player['chop_round_started_at'], $playerId]);
            self::creditResource($pdo, $playerId, 'holz', $reward);
            self::progressDailyQuest($pdo, $playerId, 'chop');

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'zone' => $zone,
            'reward' => $reward,
            'position' => round($position, 1),
            'swingsUsed' => $swingsUsed,
            'swingsLeft' => $swingsPerRound - $swingsUsed,
            'roundOver' => $roundOver,
        ];
    }

    public static function startFellRound(PDO $pdo, int $playerId): array
    {
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT * FROM players WHERE id = ? FOR UPDATE');
            $stmt->execute([$playerId]);
            $player = $stmt->fetch();

            // Kein (int)-Cast - gleiche Lektion wie beim Hacken-Cooldown (siehe dort).
            $cooldown = GameConfig::get($pdo, 'FELL_ROUND_COOLDOWN_SECONDS', self::FELL_ROUND_COOLDOWN_SECONDS) / self::gameSpeed();
            if ($player['last_fell_round_at'] !== null) {
                $readyAt = self::toEpoch($player['last_fell_round_at']) + $cooldown;
                if (self::now()->getTimestamp() < $readyAt) {
                    $pdo->rollBack();
                    Response::error('Noch nicht bereit - warte noch ' . ($readyAt - self::now()->getTimestamp()) . 's', 429);
                }
            }

            $startedAt = microtime(true);
            $pdo->prepare(
                'UPDATE players SET fell_round_started_at = ?, last_fell_round_at = UTC_TIMESTAMP() WHERE id = ?'
            )->execute([$startedAt, $playerId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'roundStartedAt' => $startedAt,
            'serverNow' => microtime(true),
            'durationSeconds' => GameConfig::get($pdo, 'FELL_ROUND_DURATION_SECONDS', self::FELL_ROUND_DURATION_SECONDS),
            'spotsTotal' => (int) GameConfig::get($pdo, 'FELL_SPOTS_PER_ROUND', self::FELL_SPOTS_PER_ROUND),
        ];
    }

    public static function finishFellRound(PDO $pdo, int $playerId, int $spotsCleared): array
    {
        $spotsPerRound = (int) GameConfig::get($pdo, 'FELL_SPOTS_PER_ROUND', self::FELL_SPOTS_PER_ROUND);
        if ($spotsCleared < 0 || $spotsCleared > $spotsPerRound) {
            Response::error('Ungültige Anzahl gesäuberter Flecken', 422);
        }

        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT * FROM players WHERE id = ? FOR UPDATE');
            $stmt->execute([$playerId]);
            $player = $stmt->fetch();

            if ($player['fell_round_started_at'] === null) {
                $pdo->rollBack();
                Response::error('Keine aktive Runde - erst eine neue starten', 409);
            }

            $durationSeconds = GameConfig::get($pdo, 'FELL_ROUND_DURATION_SECONDS', self::FELL_ROUND_DURATION_SECONDS);
            $graceSeconds = GameConfig::get($pdo, 'FELL_ROUND_GRACE_SECONDS', self::FELL_ROUND_GRACE_SECONDS);
            $elapsed = microtime(true) - (float) $player['fell_round_started_at'];
            $withinTime = $elapsed <= ($durationSeconds + $graceSeconds);

            $perSpotReward = GameConfig::get($pdo, 'FELL_PER_SPOT_REWARD', self::FELL_PER_SPOT_REWARD);
            $bonusPercent = GameConfig::get($pdo, 'FELL_BONUS_PERCENT', self::FELL_BONUS_PERCENT);
            $reward = (int) ($spotsCleared * $perSpotReward);
            $bonusApplied = $withinTime && $spotsCleared >= $spotsPerRound;
            if ($bonusApplied) {
                $reward += (int) ceil($reward * $bonusPercent / 100);
            }

            $pdo->prepare('UPDATE players SET fell_round_started_at = NULL WHERE id = ?')->execute([$playerId]);
            self::creditResource($pdo, $playerId, 'fell', $reward);
            self::progressDailyQuest($pdo, $playerId, 'fell');

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'reward' => $reward,
            'spotsCleared' => $spotsCleared,
            'bonusApplied' => $bonusApplied,
        ];
    }

    /** Hitze zum Zeitpunkt $now aus gespeichertem Wert + Zerfall seit $updatedAt, auf 0-100 geklemmt. */
    private static function forgeHeatNow(PDO $pdo, float $storedHeat, float $updatedAt, float $now): float
    {
        $elapsed = max(0.0, $now - $updatedAt);
        $decayed = $storedHeat - $elapsed * GameConfig::get($pdo, 'FORGE_DECAY_PER_SECOND', self::FORGE_DECAY_PER_SECOND);

        return max(0.0, min(100.0, $decayed));
    }

    private static function forgeAssertRoundActive(PDO $pdo, array $player, float $now): void
    {
        if ($player['forge_round_started_at'] === null) {
            Response::error('Keine aktive Runde - erst eine neue starten', 409);
        }
        $roundSeconds = GameConfig::get($pdo, 'FORGE_ROUND_SECONDS', self::FORGE_ROUND_SECONDS);
        if ($now - (float) $player['forge_round_started_at'] > $roundSeconds) {
            Response::error('Runde ist bereits abgelaufen', 409);
        }
    }

    public static function startForgeRound(PDO $pdo, int $playerId): array
    {
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT * FROM players WHERE id = ? FOR UPDATE');
            $stmt->execute([$playerId]);
            $player = $stmt->fetch();

            // Kein (int)-Cast - gleiche Lektion wie bei den anderen Minispiel-Cooldowns.
            $cooldown = GameConfig::get($pdo, 'FORGE_ROUND_COOLDOWN_SECONDS', self::FORGE_ROUND_COOLDOWN_SECONDS) / self::gameSpeed();
            if ($player['last_forge_round_at'] !== null) {
                $readyAt = self::toEpoch($player['last_forge_round_at']) + $cooldown;
                if (self::now()->getTimestamp() < $readyAt) {
                    $pdo->rollBack();
                    Response::error('Noch nicht bereit - warte noch ' . ($readyAt - self::now()->getTimestamp()) . 's', 429);
                }
            }

            $startedAt = microtime(true);
            $pdo->prepare(
                'UPDATE players SET forge_round_started_at = ?, forge_heat = 0, forge_heat_updated_at = ?,
                 forge_progress_metall = 0, last_forge_round_at = UTC_TIMESTAMP() WHERE id = ?'
            )->execute([$startedAt, $startedAt, $playerId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'roundStartedAt' => $startedAt,
            'serverNow' => microtime(true),
            'durationSeconds' => GameConfig::get($pdo, 'FORGE_ROUND_SECONDS', self::FORGE_ROUND_SECONDS),
            'decayPerSecond' => GameConfig::get($pdo, 'FORGE_DECAY_PER_SECOND', self::FORGE_DECAY_PER_SECOND),
            'bellowsBoost' => GameConfig::get($pdo, 'FORGE_BELLOWS_BOOST', self::FORGE_BELLOWS_BOOST),
            'optimalMin' => GameConfig::get($pdo, 'FORGE_OPTIMAL_MIN', self::FORGE_OPTIMAL_MIN),
            'optimalMax' => GameConfig::get($pdo, 'FORGE_OPTIMAL_MAX', self::FORGE_OPTIMAL_MAX),
            'coldThreshold' => GameConfig::get($pdo, 'FORGE_COLD_THRESHOLD', self::FORGE_COLD_THRESHOLD),
            'overheatThreshold' => GameConfig::get($pdo, 'FORGE_OVERHEAT_THRESHOLD', self::FORGE_OVERHEAT_THRESHOLD),
            'targetMetall' => (int) GameConfig::get($pdo, 'FORGE_TARGET_METALL', self::FORGE_TARGET_METALL),
        ];
    }

    public static function bellowsForge(PDO $pdo, int $playerId): array
    {
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT * FROM players WHERE id = ? FOR UPDATE');
            $stmt->execute([$playerId]);
            $player = $stmt->fetch();

            $now = microtime(true);
            self::forgeAssertRoundActive($pdo, $player, $now);

            $heat = self::forgeHeatNow($pdo, (float) $player['forge_heat'], (float) $player['forge_heat_updated_at'], $now);
            $heat = min(100.0, $heat + GameConfig::get($pdo, 'FORGE_BELLOWS_BOOST', self::FORGE_BELLOWS_BOOST));

            $pdo->prepare('UPDATE players SET forge_heat = ?, forge_heat_updated_at = ? WHERE id = ?')
                ->execute([$heat, $now, $playerId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['heat' => round($heat, 1)];
    }

    public static function hammerForge(PDO $pdo, int $playerId): array
    {
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT * FROM players WHERE id = ? FOR UPDATE');
            $stmt->execute([$playerId]);
            $player = $stmt->fetch();

            $now = microtime(true);
            self::forgeAssertRoundActive($pdo, $player, $now);

            $heat = self::forgeHeatNow($pdo, (float) $player['forge_heat'], (float) $player['forge_heat_updated_at'], $now);

            $optimalMin = GameConfig::get($pdo, 'FORGE_OPTIMAL_MIN', self::FORGE_OPTIMAL_MIN);
            $optimalMax = GameConfig::get($pdo, 'FORGE_OPTIMAL_MAX', self::FORGE_OPTIMAL_MAX);
            $coldThreshold = GameConfig::get($pdo, 'FORGE_COLD_THRESHOLD', self::FORGE_COLD_THRESHOLD);
            $overheatThreshold = GameConfig::get($pdo, 'FORGE_OVERHEAT_THRESHOLD', self::FORGE_OVERHEAT_THRESHOLD);

            if ($heat >= $optimalMin && $heat <= $optimalMax) {
                $zone = 'gut';
                $reward = (int) GameConfig::get($pdo, 'FORGE_HIT_REWARD_GOOD', self::FORGE_HIT_REWARD_GOOD);
            } elseif ($heat < $coldThreshold) {
                $zone = 'zu_kalt';
                $reward = 0;
            } elseif ($heat > $overheatThreshold) {
                $zone = 'zu_heiss';
                $reward = 0;
            } else {
                $zone = 'mittel';
                $reward = (int) GameConfig::get($pdo, 'FORGE_HIT_REWARD_OK', self::FORGE_HIT_REWARD_OK);
            }

            $targetMetall = (int) GameConfig::get($pdo, 'FORGE_TARGET_METALL', self::FORGE_TARGET_METALL);
            $roundSeconds = GameConfig::get($pdo, 'FORGE_ROUND_SECONDS', self::FORGE_ROUND_SECONDS);
            $progress = (int) $player['forge_progress_metall'] + $reward;
            $elapsedAfterHit = $now - (float) $player['forge_round_started_at'];
            $roundOver = $progress >= $targetMetall || $elapsedAfterHit >= $roundSeconds;

            $pdo->prepare(
                'UPDATE players SET forge_heat = ?, forge_heat_updated_at = ?,
                 forge_progress_metall = ?, forge_round_started_at = ? WHERE id = ?'
            )->execute([
                $heat, $now, $progress,
                $roundOver ? null : $player['forge_round_started_at'],
                $playerId,
            ]);
            self::creditResource($pdo, $playerId, 'metall', $reward);
            self::progressDailyQuest($pdo, $playerId, 'forge');

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'zone' => $zone,
            'reward' => $reward,
            'heat' => round($heat, 1),
            'progressMetall' => $progress,
            'targetMetall' => $targetMetall,
            'roundOver' => $roundOver,
        ];
    }

    /** Summe der Belohnungen für die ersten $roundsCompleted Runden (Runde 1 = base, +step je weitere Runde). */
    private static function colormatchCumulativeReward(PDO $pdo, int $roundsCompleted): int
    {
        $base = GameConfig::get($pdo, 'COLORMATCH_REWARD_BASE', self::COLORMATCH_REWARD_BASE);
        $step = GameConfig::get($pdo, 'COLORMATCH_REWARD_STEP', self::COLORMATCH_REWARD_STEP);

        // Summe von (base + step*(i-1)) für i=1..n = n*base + step*n*(n-1)/2.
        return (int) ($roundsCompleted * $base + $step * $roundsCompleted * ($roundsCompleted - 1) / 2);
    }

    public static function startColorMatch(PDO $pdo, int $playerId): array
    {
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT * FROM players WHERE id = ? FOR UPDATE');
            $stmt->execute([$playerId]);
            $player = $stmt->fetch();

            // Kein (int)-Cast - gleiche Lektion wie bei den anderen Minispiel-Cooldowns.
            $cooldown = GameConfig::get($pdo, 'COLORMATCH_ROUND_COOLDOWN_SECONDS', self::COLORMATCH_ROUND_COOLDOWN_SECONDS) / self::gameSpeed();
            if ($player['last_colormatch_round_at'] !== null) {
                $readyAt = self::toEpoch($player['last_colormatch_round_at']) + $cooldown;
                if (self::now()->getTimestamp() < $readyAt) {
                    $pdo->rollBack();
                    Response::error('Noch nicht bereit - warte noch ' . ($readyAt - self::now()->getTimestamp()) . 's', 429);
                }
            }

            $rounds = (int) GameConfig::get($pdo, 'COLORMATCH_ROUNDS', self::COLORMATCH_ROUNDS);
            $colorCount = (int) GameConfig::get($pdo, 'COLORMATCH_COLOR_COUNT', self::COLORMATCH_COLOR_COUNT);

            $sequence = [];
            for ($i = 0; $i < $rounds; $i++) {
                $sequence[] = random_int(0, $colorCount - 1);
            }

            $pdo->prepare(
                'UPDATE players SET colormatch_sequence = ?, colormatch_round = 0, last_colormatch_round_at = UTC_TIMESTAMP() WHERE id = ?'
            )->execute([implode(',', $sequence), $playerId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            // Komplett mitgegeben, nicht nur Runde 1 - der Client muss die wachsende Folge
            // sowieso vorspielen/animieren, das ist kein Geheimnis vor dem Spieler (siehe
            // Kommentar bei den Konstanten oben). Die tatsächliche WERTUNG prüft trotzdem
            // ausschließlich der Server (submitColorMatchRound()).
            'sequence' => $sequence,
            'roundsTotal' => $rounds,
            'colorCount' => $colorCount,
            'consolationMin' => (int) GameConfig::get($pdo, 'COLORMATCH_CONSOLATION_MIN', self::COLORMATCH_CONSOLATION_MIN),
        ];
    }

    public static function submitColorMatchRound(PDO $pdo, int $playerId, array $taps): array
    {
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT * FROM players WHERE id = ? FOR UPDATE');
            $stmt->execute([$playerId]);
            $player = $stmt->fetch();

            if ($player['colormatch_sequence'] === null) {
                $pdo->rollBack();
                Response::error('Keine aktive Runde - erst eine neue starten', 409);
            }

            $sequence = array_map('intval', explode(',', $player['colormatch_sequence']));
            $roundsTotal = count($sequence);
            $alreadyCompleted = (int) $player['colormatch_round'];
            $attemptingRound = $alreadyCompleted + 1;
            $expected = array_slice($sequence, 0, $attemptingRound);

            $correct = $taps === $expected;
            $complete = !$correct || $attemptingRound >= $roundsTotal;
            $reward = null;

            if (!$complete) {
                // Runde geschafft, aber noch nicht die letzte - Folge bleibt aktiv, Fortschritt
                // hochzählen, noch keine Belohnung (die gibt es erst am Ende, ob durch vollen
                // Erfolg oder Scheitern).
                $pdo->prepare('UPDATE players SET colormatch_round = ? WHERE id = ?')->execute([$attemptingRound, $playerId]);
            } else {
                // Entweder falsch getippt (Scheitern) ODER die letzte Runde korrekt geschafft
                // (voller Erfolg) - in beiden Fällen endet die Sitzung jetzt und es gibt eine
                // Belohnung (mindestens den Trostpreis, auch bei Scheitern in Runde 1).
                $roundsReached = $correct ? $attemptingRound : $alreadyCompleted;
                $consolationMin = (int) GameConfig::get($pdo, 'COLORMATCH_CONSOLATION_MIN', self::COLORMATCH_CONSOLATION_MIN);
                $reward = max($consolationMin, self::colormatchCumulativeReward($pdo, $roundsReached));

                $pdo->prepare('UPDATE players SET colormatch_sequence = NULL, colormatch_round = 0 WHERE id = ?')
                    ->execute([$playerId]);
                self::creditResource($pdo, $playerId, 'pigment', $reward);
                self::progressDailyQuest($pdo, $playerId, 'colormatch');
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $result = [
            'correct' => $correct,
            'complete' => $complete,
            'round' => $attemptingRound,
            'roundsTotal' => $roundsTotal,
        ];
        if ($complete) {
            $result['roundsReached'] = $roundsReached;
            $result['reward'] = $reward;
        }

        return $result;
    }

    /** Vor dem ersten Verein nur einfache Qualität - die Werkstatt-Upgrades kommen erst mit dem Verein. */
    public static function personalCraft(PDO $pdo, int $playerId, int $equipmentTypeId): array
    {
        $pdo->beginTransaction();

        try {
            self::assertNoClubYet($pdo, $playerId);

            $stmt = $pdo->prepare('SELECT * FROM players WHERE id = ? FOR UPDATE');
            $stmt->execute([$playerId]);
            $player = $stmt->fetch();

            $levelStmt = $pdo->prepare('SELECT * FROM equipment_levels WHERE equipment_type_id = ? AND quality_level = 1');
            $levelStmt->execute([$equipmentTypeId]);
            $level = $levelStmt->fetch();
            if ($level === false) {
                $pdo->rollBack();
                Response::error('Unbekannte Ausrüstung', 404);
            }

            if ($player['holz'] < $level['cost_holz'] || $player['fell'] < $level['cost_fell']
                || $player['metall'] < $level['cost_metall'] || $player['pigment'] < $level['cost_pigment']) {
                $pdo->rollBack();
                Response::error('Nicht genug Material', 422);
            }

            $pdo->prepare(
                'UPDATE players SET holz = holz - ?, fell = fell - ?, metall = metall - ?, pigment = pigment - ? WHERE id = ?'
            )->execute([$level['cost_holz'], $level['cost_fell'], $level['cost_metall'], $level['cost_pigment'], $playerId]);

            $pdo->prepare('INSERT INTO player_equipment (player_id, equipment_type_id, quality_level) VALUES (?, ?, 1)')
                ->execute([$playerId, $equipmentTypeId]);
            $newId = (int) $pdo->lastInsertId();

            // Erstes Stück dieser Art automatisch anziehen - neue Spieler sehen ihr Avatar-Bild
            // sofort, ohne manuell in den Kleiderschrank zu müssen. Weitere Duplikate derselben
            // Art bleiben unangezogen im Schrank, bis der Spieler aktiv wechselt.
            $alreadyEquippedStmt = $pdo->prepare(
                'SELECT 1 FROM player_equipment WHERE player_id = ? AND equipment_type_id = ? AND is_equipped = 1'
            );
            $alreadyEquippedStmt->execute([$playerId, $equipmentTypeId]);
            if ($alreadyEquippedStmt->fetch() === false) {
                $pdo->prepare('UPDATE player_equipment SET is_equipped = 1 WHERE id = ?')->execute([$newId]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['status' => 'ok'];
    }

    /**
     * An-/Ausziehen persönlicher (Vor-Vereins-)Ausrüstung - rein kosmetisch (siehe Migration 024),
     * KEINE der Eignungsprüfungen liest is_equipped. Anziehen ist implizit exklusiv je
     * Ausrüstungsart: alle anderen eigenen Zeilen derselben equipment_type_id werden in
     * derselben Transaktion zuerst ausgezogen (man trägt immer nur ein Stück je Art).
     */
    public static function setPersonalEquipped(PDO $pdo, int $playerId, int $playerEquipmentId, bool $equipped): array
    {
        $pdo->beginTransaction();

        try {
            $itemStmt = $pdo->prepare('SELECT * FROM player_equipment WHERE id = ? AND player_id = ? FOR UPDATE');
            $itemStmt->execute([$playerEquipmentId, $playerId]);
            $item = $itemStmt->fetch();
            if ($item === false) {
                $pdo->rollBack();
                Response::error('Ausrüstung gehört nicht dir', 403);
            }

            if ($equipped) {
                $pdo->prepare('UPDATE player_equipment SET is_equipped = 0 WHERE player_id = ? AND equipment_type_id = ?')
                    ->execute([$playerId, $item['equipment_type_id']]);
            }
            $pdo->prepare('UPDATE player_equipment SET is_equipped = ? WHERE id = ?')
                ->execute([$equipped ? 1 : 0, $playerEquipmentId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['status' => 'ok'];
    }

    /** Überführt die persönliche Vorstufen-Ausrüstung in den Verein - sie geht beim Eintritt nicht verloren. */
    private static function transferPersonalEquipment(PDO $pdo, int $playerId, int $clubId, ?int $memberId): void
    {
        $stmt = $pdo->prepare('SELECT * FROM player_equipment WHERE player_id = ?');
        $stmt->execute([$playerId]);

        foreach ($stmt->fetchAll() as $item) {
            // Nur die aktuell angezogene Zeile je Art geht direkt an den neuen Mitglieds-Slot -
            // unangezogene Duplikate landen unzugewiesen im Vereins-Pool, aus dem sich jedes
            // Mitglied später per Selbstbedienung (assignEquipment()) bedienen kann.
            $assignTo = ((bool) $item['is_equipped']) ? $memberId : null;
            $pdo->prepare(
                'INSERT INTO club_equipment (club_id, equipment_type_id, quality_level, assigned_member_id) VALUES (?, ?, ?, ?)'
            )->execute([$clubId, $item['equipment_type_id'], $item['quality_level'], $assignTo]);
        }

        $pdo->prepare('DELETE FROM player_equipment WHERE player_id = ?')->execute([$playerId]);
    }

    // --- Vereinsgründung / Mitgliedschaft ---------------------------------

    public static function foundClub(PDO $pdo, int $playerId, string $name): array
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 60) {
            Response::error('Ungültiger Vereinsname', 422);
        }

        if (self::findClubAsObmann($pdo, $playerId) !== false) {
            Response::error('Du führst bereits einen Verein', 409);
        }
        if (self::findMembership($pdo, $playerId) !== false) {
            Response::error('Du bist bereits Mitglied in einem Verein - erst austreten', 409);
        }
        if (!self::hasOwnMaskeAndFell($pdo, $playerId)) {
            Response::error('Du brauchst zuerst eine eigene Maske und ein Fell, bevor du einen Verein gründen kannst', 403);
        }
        if (!self::hasCompletedSoloLauf($pdo, $playerId)) {
            Response::error('Du musst zuerst einen Solo-Lauf bestehen, bevor du einen Verein gründen kannst', 403);
        }

        try {
            $pdo->prepare('INSERT INTO clubs (name, obmann_player_id) VALUES (?, ?)')
                ->execute([$name, $playerId]);
        } catch (PDOException $e) {
            if ((int) $e->getCode() === 23000 || str_contains($e->getMessage(), '1062')) {
                Response::error('Vereinsname bereits vergeben', 409);
            }
            throw $e;
        }

        $clubId = (int) $pdo->lastInsertId();

        // Der Obmann bekommt selbst einen club_members-Eintrag (Rolle "vorsteher") - trägt
        // dadurch wie jedes andere Mitglied eigene, zuweisbare Ausrüstung (wichtig für den
        // Avatar: ohne das gäbe es keinen Ort, an dem seine eigene Maske/Fell "getragen" würde)
        // und zählt korrekt für Mitgliederzahl/Veranstaltungs-Eignungsprüfung mit.
        $pdo->prepare("INSERT INTO club_members (club_id, player_id, role) VALUES (?, ?, 'vorsteher')")
            ->execute([$clubId, $playerId]);
        $obmannMemberId = (int) $pdo->lastInsertId();

        self::transferPersonalEquipment($pdo, $playerId, $clubId, $obmannMemberId);

        return ['clubId' => $clubId];
    }

    public static function applyToClub(PDO $pdo, int $playerId, int $clubId, string $requestedRole): array
    {
        if (self::findClubAsObmann($pdo, $playerId) !== false) {
            Response::error('Als Obmann kannst du dich keinem Verein anschließen', 409);
        }
        if (self::findMembership($pdo, $playerId) !== false) {
            Response::error('Du bist bereits Mitglied in einem Verein', 409);
        }
        if (!self::hasOwnMaskeAndFell($pdo, $playerId)) {
            Response::error('Du brauchst zuerst eine eigene Maske und ein Fell, bevor du dich bewerben kannst', 403);
        }
        if (!self::hasCompletedSoloLauf($pdo, $playerId)) {
            Response::error('Du musst zuerst einen Solo-Lauf bestehen, bevor du dich bewerben kannst', 403);
        }

        $clubStmt = $pdo->prepare('SELECT 1 FROM clubs WHERE id = ?');
        $clubStmt->execute([$clubId]);
        if ($clubStmt->fetch() === false) {
            Response::error('Verein existiert nicht', 404);
        }

        $pending = $pdo->prepare("SELECT 1 FROM applications WHERE player_id = ? AND status = 'pending'");
        $pending->execute([$playerId]);
        if ($pending->fetch() !== false) {
            Response::error('Du hast bereits eine offene Bewerbung', 409);
        }

        $pdo->prepare(
            'INSERT INTO applications (player_id, club_id, requested_role) VALUES (?, ?, ?)'
        )->execute([$playerId, $clubId, $requestedRole]);

        return ['applicationId' => (int) $pdo->lastInsertId()];
    }

    /**
     * Obmann ODER Kassier sieht offene Bewerbungen für den eigenen Verein, inkl. der ECHTEN,
     * selbst gebastelten Maske des Bewerbers (aus player_equipment, nicht vom Client behauptet -
     * sonst könnte sich jeder eine bessere Maske ausdenken als er tatsächlich besitzt).
     */
    public static function listApplications(PDO $pdo, int $callerPlayerId): array
    {
        $clubId = self::findPlayerClubId($pdo, $callerPlayerId);
        if ($clubId === null) {
            Response::error('Kein eigener Verein', 403);
        }
        $clubStmt = $pdo->prepare('SELECT * FROM clubs WHERE id = ?');
        $clubStmt->execute([$clubId]);
        $club = $clubStmt->fetch();
        if ((int) $club['obmann_player_id'] !== $callerPlayerId) {
            $membership = self::findMembership($pdo, $callerPlayerId);
            if ($membership === false || $membership['permission'] !== 'kassier') {
                Response::error('Keine Berechtigung', 403);
            }
        }

        $stmt = $pdo->prepare(
            "SELECT a.id, a.requested_role, a.created_at, p.username,
                    (SELECT et.name FROM player_equipment pe
                     JOIN equipment_types et ON et.id = pe.equipment_type_id
                     WHERE pe.player_id = a.player_id AND et.type = 'maske'
                     ORDER BY pe.quality_level DESC LIMIT 1) AS preview_equipment_name
             FROM applications a
             JOIN players p ON p.id = a.player_id
             WHERE a.club_id = ? AND a.status = 'pending'
             ORDER BY a.created_at ASC"
        );
        $stmt->execute([$club['id']]);

        return ['applications' => array_map(fn ($a) => [
            'id' => (int) $a['id'],
            'username' => $a['username'],
            'requestedRole' => $a['requested_role'],
            'previewEquipmentName' => $a['preview_equipment_name'],
            'createdAt' => self::toEpoch($a['created_at']),
        ], $stmt->fetchAll())];
    }

    public static function decideApplication(PDO $pdo, int $callerPlayerId, int $applicationId, bool $accept): array
    {
        $pdo->beginTransaction();

        try {
            $club = self::lockOwnClubAsAdmin($pdo, $callerPlayerId);

            $appStmt = $pdo->prepare("SELECT * FROM applications WHERE id = ? AND club_id = ? AND status = 'pending' FOR UPDATE");
            $appStmt->execute([$applicationId, $club['id']]);
            $application = $appStmt->fetch();
            if ($application === false) {
                $pdo->rollBack();
                Response::error('Bewerbung existiert nicht oder ist bereits entschieden', 404);
            }

            if ($accept) {
                $countStmt = $pdo->prepare('SELECT COUNT(*) FROM club_members WHERE club_id = ?');
                $countStmt->execute([$club['id']]);
                if ((int) $countStmt->fetchColumn() >= self::memberCap($pdo, (int) $club['level'])) {
                    $pdo->rollBack();
                    Response::error('Verein hat keine freien Mitgliedsplätze mehr', 409);
                }

                // Zwischen Bewerbung und Entscheidung könnte der Bewerber anderswo aufgenommen
                // worden sein - nochmal prüfen statt blind einzutragen.
                if (self::findMembership($pdo, (int) $application['player_id']) !== false) {
                    $pdo->prepare("UPDATE applications SET status = 'rejected', decided_at = UTC_TIMESTAMP() WHERE id = ?")
                        ->execute([$applicationId]);
                    $pdo->commit();
                    Response::error('Bewerber ist inzwischen bereits in einem anderen Verein', 409);
                }

                $pdo->prepare(
                    'INSERT INTO club_members (club_id, player_id, role) VALUES (?, ?, ?)'
                )->execute([$club['id'], $application['player_id'], $application['requested_role']]);
                $newMemberId = (int) $pdo->lastInsertId();

                self::transferPersonalEquipment($pdo, (int) $application['player_id'], (int) $club['id'], $newMemberId);
            }

            $pdo->prepare(
                "UPDATE applications SET status = ?, decided_at = UTC_TIMESTAMP() WHERE id = ?"
            )->execute([$accept ? 'accepted' : 'rejected', $applicationId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['status' => $accept ? 'accepted' : 'rejected'];
    }

    /**
     * Ernennt/entzieht die Kassier-Berechtigung. Bewusst nur der Obmann selbst darf das - sonst
     * könnte sich ein Kassier (oder ein von ihm ernannter zweiter Kassier) eigenmächtig weitere
     * Kassiere ernennen. lockOwnClub() (nicht lockOwnClubAsAdmin()) ist hier also richtig.
     */
    public static function setMemberPermission(PDO $pdo, int $obmannPlayerId, int $memberId, string $permission): array
    {
        if (!in_array($permission, ['mitglied', 'kassier'], true)) {
            Response::error('Ungültige Berechtigung', 422);
        }

        $club = self::lockOwnClub($pdo, $obmannPlayerId);

        $memberStmt = $pdo->prepare('SELECT player_id FROM club_members WHERE id = ? AND club_id = ?');
        $memberStmt->execute([$memberId, $club['id']]);
        $member = $memberStmt->fetch();
        if ($member === false) {
            Response::error('Mitglied gehört nicht zu diesem Verein', 403);
        }
        if ((int) $member['player_id'] === $obmannPlayerId) {
            Response::error('Der Obmann braucht keine Kassier-Berechtigung', 422);
        }

        $pdo->prepare('UPDATE club_members SET permission = ? WHERE id = ?')->execute([$permission, $memberId]);

        return ['status' => 'ok', 'permission' => $permission];
    }

    // --- Werkstatt ---------------------------------------------------------

    public static function queueWorkshopItem(PDO $pdo, int $callerPlayerId, int $equipmentTypeId, int $qualityLevel, int $quantity): array
    {
        if ($quantity < 1 || $quantity > 20) {
            Response::error('Ungültige Stückzahl', 422);
        }

        $pdo->beginTransaction();

        try {
            $club = self::lockOwnClubAsAdmin($pdo, $callerPlayerId);
            $club = self::advanceClub($pdo, $club);

            $levelStmt = $pdo->prepare('SELECT * FROM equipment_levels WHERE equipment_type_id = ? AND quality_level = ?');
            $levelStmt->execute([$equipmentTypeId, $qualityLevel]);
            $level = $levelStmt->fetch();
            if ($level === false) {
                $pdo->rollBack();
                Response::error('Unbekannte Ausrüstung/Qualitätsstufe', 404);
            }

            $costHolz = (int) $level['cost_holz'] * $quantity;
            $costFell = (int) $level['cost_fell'] * $quantity;
            $costMetall = (int) $level['cost_metall'] * $quantity;
            $costPigment = (int) $level['cost_pigment'] * $quantity;

            if ($club['holz'] < $costHolz || $club['fell'] < $costFell || $club['metall'] < $costMetall || $club['pigment'] < $costPigment) {
                $pdo->rollBack();
                Response::error('Nicht genug Material', 422);
            }

            $pdo->prepare(
                'UPDATE clubs SET holz = holz - ?, fell = fell - ?, metall = metall - ?, pigment = pigment - ? WHERE id = ?'
            )->execute([$costHolz, $costFell, $costMetall, $costPigment, $club['id']]);

            // Virtuelle Zeitverkettung: der neue Auftrag startet erst, wenn der bisher letzte
            // fertig ist - nicht "jetzt" - sonst würde ein lange abwesender Spieler nur einen
            // fertigen Auftrag vorfinden statt der ganzen geplanten Kette (gleiche Lektion wie
            // bei Starforges Werft-Warteschlange).
            $lastStmt = $pdo->prepare('SELECT MAX(finishes_at) FROM workshop_queue WHERE club_id = ?');
            $lastStmt->execute([$club['id']]);
            $lastFinish = $lastStmt->fetchColumn();

            $start = $lastFinish !== null && $lastFinish > self::now()->format('Y-m-d H:i:s')
                ? new DateTimeImmutable($lastFinish, new DateTimeZone('UTC'))
                : self::now();

            $durationSeconds = (int) ($level['craft_seconds'] * $quantity / self::gameSpeed());
            $finish = $start->modify("+{$durationSeconds} seconds");

            $pdo->prepare(
                'INSERT INTO workshop_queue (club_id, equipment_type_id, quality_level, quantity, started_at, finishes_at)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([
                $club['id'], $equipmentTypeId, $qualityLevel, $quantity,
                $start->format('Y-m-d H:i:s'), $finish->format('Y-m-d H:i:s'),
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['queueId' => (int) $pdo->lastInsertId()];
    }

    /**
     * Zweiter, teurerer Weg zu Ausrüstung neben queueWorkshopItem(): kein Material, keine
     * Zeitverkettung - sofort gegen Kasse, direkt in club_equipment. Ersetzt die Material-Route
     * NICHT, sie bleibt die günstigere/langsamere Alternative (siehe Migration 021-Kommentar:
     * Qualität 3 kostet bewusst mehr als ein einzelner Tier-3-Event-Sieg).
     */
    public static function buyClubEquipmentWithCredits(PDO $pdo, int $callerPlayerId, int $equipmentTypeId, int $qualityLevel): array
    {
        if ($qualityLevel < 1 || $qualityLevel > 3) {
            Response::error('Ungültige Qualitätsstufe', 422);
        }

        $pdo->beginTransaction();

        try {
            $club = self::lockOwnClubAsAdmin($pdo, $callerPlayerId);
            $club = self::advanceClub($pdo, $club);

            $levelStmt = $pdo->prepare('SELECT * FROM equipment_levels WHERE equipment_type_id = ? AND quality_level = ?');
            $levelStmt->execute([$equipmentTypeId, $qualityLevel]);
            $level = $levelStmt->fetch();
            if ($level === false) {
                $pdo->rollBack();
                Response::error('Unbekannte Ausrüstung/Qualitätsstufe', 404);
            }

            $cost = (int) $level['cost_credits'];
            if ($club['credits'] < $cost) {
                $pdo->rollBack();
                Response::error('Nicht genug Kasse', 422);
            }

            $pdo->prepare('UPDATE clubs SET credits = credits - ? WHERE id = ?')->execute([$cost, $club['id']]);
            $pdo->prepare('INSERT INTO club_equipment (club_id, equipment_type_id, quality_level) VALUES (?, ?, ?)')
                ->execute([$club['id'], $equipmentTypeId, $qualityLevel]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['status' => 'ok'];
    }

    /**
     * Obmann UND Kassier dürfen weiterhin frei umverteilen (unverändertes Verhalten,
     * Kassier-Rechte siehe lockOwnClubAsAdmin()). Ein einfaches Mitglied darf sich NUR aus
     * unzugewiesener Ausrüstung bedienen oder eigene wieder ausziehen - kein Stehlen von
     * Ausrüstung, die einem ANDEREN Mitglied zugewiesen ist. Keine neue Exklusivität (ein
     * Mitglied konnte schon immer mehrere zugewiesene Stücke halten), nur die Frage WER
     * zuweisen darf ändert sich.
     */
    public static function assignEquipment(PDO $pdo, int $callerPlayerId, int $equipmentId, ?int $memberId): array
    {
        $pdo->beginTransaction();

        try {
            $obmannClub = self::findClubAsObmann($pdo, $callerPlayerId);
            $isObmann = $obmannClub !== false;
            $callerMembership = self::findMembership($pdo, $callerPlayerId);
            $isKassier = $callerMembership !== false && $callerMembership['permission'] === 'kassier';
            $isAdmin = $isObmann || $isKassier;

            if ($isObmann) {
                $clubId = (int) $obmannClub['id'];
            } elseif ($callerMembership !== false) {
                $clubId = (int) $callerMembership['club_id'];
            } else {
                $pdo->rollBack();
                Response::error('Kein eigener Verein', 403);
            }

            $itemStmt = $pdo->prepare('SELECT * FROM club_equipment WHERE id = ? AND club_id = ? FOR UPDATE');
            $itemStmt->execute([$equipmentId, $clubId]);
            $item = $itemStmt->fetch();
            if ($item === false) {
                $pdo->rollBack();
                Response::error('Ausrüstung gehört nicht zu diesem Verein', 403);
            }

            if (!$isAdmin) {
                $callerMemberId = (int) $callerMembership['id'];
                $currentAssignee = $item['assigned_member_id'] !== null ? (int) $item['assigned_member_id'] : null;
                $targetIsSelfOrNull = $memberId === null || $memberId === $callerMemberId;
                $currentIsSelfOrNull = $currentAssignee === null || $currentAssignee === $callerMemberId;
                if (!$targetIsSelfOrNull || !$currentIsSelfOrNull) {
                    $pdo->rollBack();
                    Response::error('Du darfst nur unzugewiesene Ausrüstung dir selbst an- oder ausziehen', 403);
                }
            }

            if ($memberId !== null) {
                $memberStmt = $pdo->prepare('SELECT 1 FROM club_members WHERE id = ? AND club_id = ?');
                $memberStmt->execute([$memberId, $clubId]);
                if ($memberStmt->fetch() === false) {
                    $pdo->rollBack();
                    Response::error('Mitglied gehört nicht zu diesem Verein', 403);
                }
            }

            $pdo->prepare('UPDATE club_equipment SET assigned_member_id = ? WHERE id = ?')
                ->execute([$memberId, $equipmentId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['status' => 'ok'];
    }

    // --- Training ------------------------------------------------------------

    public static function queueTraining(PDO $pdo, int $obmannPlayerId, int $memberId): array
    {
        $pdo->beginTransaction();

        try {
            $club = self::lockOwnClub($pdo, $obmannPlayerId);

            $memberStmt = $pdo->prepare("SELECT * FROM club_members WHERE id = ? AND club_id = ? FOR UPDATE");
            $memberStmt->execute([$memberId, $club['id']]);
            $member = $memberStmt->fetch();
            if ($member === false) {
                $pdo->rollBack();
                Response::error('Mitglied gehört nicht zu diesem Verein', 403);
            }
            if ($member['status'] !== 'available') {
                $pdo->rollBack();
                Response::error('Mitglied ist bereits im Training oder verletzt', 409);
            }

            $targetLevel = (int) $member['level'] + 1;
            $cost = (int) ($targetLevel * GameConfig::get($pdo, 'TRAINING_CREDITS_PER_LEVEL', self::TRAINING_CREDITS_PER_LEVEL));

            $club = self::advanceClub($pdo, $club);
            if ($club['credits'] < $cost) {
                $pdo->rollBack();
                Response::error('Nicht genug Kasse für Training', 422);
            }

            $pdo->prepare('UPDATE clubs SET credits = credits - ? WHERE id = ?')->execute([$cost, $club['id']]);
            $pdo->prepare("UPDATE club_members SET status = 'training' WHERE id = ?")->execute([$memberId]);

            $durationSeconds = (int) (GameConfig::get($pdo, 'TRAINING_SECONDS_PER_LEVEL', self::TRAINING_SECONDS_PER_LEVEL) / self::gameSpeed());
            $start = self::now();
            $finish = $start->modify("+{$durationSeconds} seconds");

            $pdo->prepare(
                'INSERT INTO training_queue (club_id, member_id, target_level, started_at, finishes_at) VALUES (?, ?, ?, ?, ?)'
            )->execute([$club['id'], $memberId, $targetLevel, $start->format('Y-m-d H:i:s'), $finish->format('Y-m-d H:i:s')]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['queueId' => (int) $pdo->lastInsertId()];
    }

    // --- Veranstaltungen / Buchungen ------------------------------------------

    private const EVENT_PREP_BASELINE_WEIGHT = 30.0;
    private const EVENT_PREP_MEMBER_LEVEL_WEIGHT = 8.0;
    private const EVENT_PREP_POTION_BONUS_DEFAULT = 60;

    /**
     * Vorbereitungs-Score eines Vereins zum Auflösungszeitpunkt - bewusst MONOTON (Summe des
     * jeweils BESTEN Leistungswerts je besessener Ausrüstungsart, nicht Durchschnitt), damit
     * zusätzlicher Besitz den Score nie senkt. $minMembers begrenzt die Mitglieder-Zählung auf
     * die Top-Level verfügbarer Mitglieder (nicht alle) - ein Verein mit vielen Anfängern soll
     * nicht automatisch schlechter dastehen als einer mit wenigen starken. $preparationBonus
     * kommt vom optionalen Vorbereitungs-Trank (siehe applyToEvent()) und gilt nur für diese eine
     * Bewerbung. EVENT_PREP_BASELINE_WEIGHT garantiert JEDEM zugelassenen Bewerber ein Gewicht
     * > 0 - Direction-A-Entscheidung war eine gewichtete Lotterie statt Determinismus, daher darf
     * kein zugelassener Bewerber eine Gewinnchance von praktisch 0 haben.
     */
    private static function clubPreparationScore(PDO $pdo, int $clubId, int $minMembers, int $preparationBonus): float
    {
        $equipStmt = $pdo->prepare(
            'SELECT SUM(best) FROM (
                SELECT MAX(el.performance_value) AS best
                FROM club_equipment ce
                JOIN equipment_levels el ON el.equipment_type_id = ce.equipment_type_id AND el.quality_level = ce.quality_level
                WHERE ce.club_id = ? GROUP BY ce.equipment_type_id
            ) x'
        );
        $equipStmt->execute([$clubId]);
        $equipmentScore = (float) ($equipStmt->fetchColumn() ?? 0);

        $minMembers = max(1, $minMembers);
        $memberStmt = $pdo->prepare(
            'SELECT level FROM club_members WHERE club_id = ? AND status = "available" ORDER BY level DESC LIMIT ?'
        );
        $memberStmt->bindValue(1, $clubId, PDO::PARAM_INT);
        $memberStmt->bindValue(2, $minMembers, PDO::PARAM_INT);
        $memberStmt->execute();
        $memberLevelWeight = GameConfig::get($pdo, 'EVENT_PREP_MEMBER_LEVEL_WEIGHT', self::EVENT_PREP_MEMBER_LEVEL_WEIGHT);
        $memberScore = array_sum($memberStmt->fetchAll(PDO::FETCH_COLUMN)) * $memberLevelWeight;

        $baseline = GameConfig::get($pdo, 'EVENT_PREP_BASELINE_WEIGHT', self::EVENT_PREP_BASELINE_WEIGHT);

        return $baseline + $equipmentScore + $memberScore + $preparationBonus;
    }

    /**
     * Gewichtete Ziehung ohne Zurücklegen: wiederholt einen Bewerber proportional zu seinem
     * Gewicht aus dem verbleibenden Pool ziehen, bis $maxWinners Plätze belegt sind oder keine
     * Bewerber mehr übrig sind. Reine Funktion (kein PDO, kein Response::error) - bewusst so
     * gehalten, damit tests.php sie direkt in einer engen Schleife aufrufen kann, ohne über die
     * HTTP-API zu müssen.
     *
     * @param array<int,float> $clubWeights clubId => Gewicht
     * @return array<int> gezogene clubIds, Reihenfolge = Ziehungsreihenfolge
     */
    public static function weightedWinnerSelection(array $clubWeights, int $maxWinners): array
    {
        $pool = $clubWeights;
        $winners = [];

        while (count($winners) < $maxWinners && $pool !== []) {
            $total = array_sum($pool);
            if ($total <= 0) {
                // Sollte wegen der Baseline nie vorkommen - Sicherheitsnetz: gleichverteilt ziehen.
                $pickKey = array_rand($pool);
            } else {
                $roll = random_int(0, (int) ($total * 1000000)) / 1000000;
                $cumulative = 0.0;
                $pickKey = array_key_first($pool);
                foreach ($pool as $clubId => $weight) {
                    $cumulative += $weight;
                    if ($roll <= $cumulative) {
                        $pickKey = $clubId;
                        break;
                    }
                }
            }
            $winners[] = $pickKey;
            unset($pool[$pickKey]);
        }

        return $winners;
    }

    /**
     * Läuft am Anfang JEDER Anfrage: löst alle Events auf, deren Bewerbungsfrist abgelaufen ist.
     * Über GET_LOCK serialisiert, damit nicht zwei parallele Anfragen dieselbe Auslosung doppelt
     * durchführen (gleiches Muster wie Starforges globale Flotten-Auflösung).
     */
    public static function resolveDueEvents(PDO $pdo): void
    {
        $pdo->query("SELECT GET_LOCK('perchten_event_resolution', 5)")->fetchColumn();

        try {
            $stmt = $pdo->query(
                "SELECT id, min_members, max_winners, reward_credits, reward_reputation,
                        reward_holz, reward_fell, reward_metall, reward_pigment,
                        season_id, is_finale
                 FROM events WHERE resolved = 0 AND application_deadline <= UTC_TIMESTAMP()"
            );

            foreach ($stmt->fetchAll() as $event) {
                $pdo->beginTransaction();
                try {
                    $appsStmt = $pdo->prepare('SELECT club_id, preparation_bonus FROM event_applications WHERE event_id = ?');
                    $appsStmt->execute([$event['id']]);
                    $applications = $appsStmt->fetchAll();

                    $clubWeights = [];
                    foreach ($applications as $app) {
                        $clubId = (int) $app['club_id'];
                        $clubWeights[$clubId] = self::clubPreparationScore(
                            $pdo, $clubId, (int) $event['min_members'], (int) $app['preparation_bonus']
                        );
                    }
                    $clubIds = array_keys($clubWeights);

                    $winners = self::weightedWinnerSelection($clubWeights, (int) $event['max_winners']);

                    foreach ($clubIds as $clubId) {
                        $won = in_array($clubId, $winners, true);
                        $pdo->prepare(
                            'INSERT INTO event_results (event_id, club_id, outcome, reward_credits_awarded, reward_reputation_awarded,
                             reward_holz_awarded, reward_fell_awarded, reward_metall_awarded, reward_pigment_awarded)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                        )->execute([
                            $event['id'], $clubId, $won ? 'won' : 'lost',
                            $won ? $event['reward_credits'] : 0,
                            $won ? $event['reward_reputation'] : 0,
                            $won ? $event['reward_holz'] : 0,
                            $won ? $event['reward_fell'] : 0,
                            $won ? $event['reward_metall'] : 0,
                            $won ? $event['reward_pigment'] : 0,
                        ]);

                        if ($won) {
                            $pdo->prepare(
                                'UPDATE clubs SET credits = credits + ?, reputation = reputation + ?,
                                 holz = holz + ?, fell = fell + ?, metall = metall + ?, pigment = pigment + ?
                                 WHERE id = ?'
                            )->execute([
                                $event['reward_credits'], $event['reward_reputation'],
                                $event['reward_holz'], $event['reward_fell'], $event['reward_metall'], $event['reward_pigment'],
                                $clubId,
                            ]);
                        }
                    }

                    $pdo->prepare('UPDATE events SET resolved = 1 WHERE id = ?')->execute([$event['id']]);
                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }

                if ($event['season_id'] !== null && (int) $event['is_finale'] === 1) {
                    self::resolveSeason($pdo, (int) $event['season_id']);
                }
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('perchten_event_resolution')")->fetchColumn();
        }
    }

    /**
     * Läuft wie resolveDueEvents() am Anfang jeder Anfrage, aber mit eigenem GET_LOCK (eigener
     * Namensraum, keine unnötige Kontention mit der Vereins-Veranstaltungs-Auflösung) und OHNE
     * Zufallsauslosung: löst zum TERMIN (slot_at) auf, nicht zur Bewerbungsfrist (siehe Migration
     * 019-Kommentar) - jeder Bewerber, der zum Termin noch die Mindest-Ausrüstungsqualität UND
     * weiterhin Maske+Fell besitzt, besteht. "Client nie vertrauen"-Nachprüfung analog
     * maskVariantAllowed(): zwischen Anmeldung und Termin könnte sich die eigene Ausrüstung
     * geändert haben - der serverseitige Zustand JETZT entscheidet, nicht der Zustand bei der
     * Anmeldung.
     */
    public static function resolveDueSoloLaeufe(PDO $pdo): void
    {
        $pdo->query("SELECT GET_LOCK('perchten_solo_lauf_resolution', 5)")->fetchColumn();

        try {
            $stmt = $pdo->query(
                "SELECT id, min_equipment_quality, reward_holz, reward_fell, reward_metall, reward_pigment
                 FROM solo_events WHERE resolved = 0 AND slot_at <= UTC_TIMESTAMP()"
            );

            foreach ($stmt->fetchAll() as $event) {
                $pdo->beginTransaction();
                try {
                    $appsStmt = $pdo->prepare(
                        "SELECT player_id FROM solo_event_applications WHERE solo_event_id = ? AND status = 'pending'"
                    );
                    $appsStmt->execute([$event['id']]);
                    $playerIds = $appsStmt->fetchAll(PDO::FETCH_COLUMN);

                    foreach ($playerIds as $playerId) {
                        $stillHasEquipment = self::hasOwnMaskeAndFell($pdo, (int) $playerId);
                        $stillQualifies = self::ownMaskeQuality($pdo, (int) $playerId) >= (int) $event['min_equipment_quality'];
                        $passed = $stillHasEquipment && $stillQualifies;

                        $pdo->prepare(
                            "UPDATE solo_event_applications
                             SET status = ?, resolved_at = UTC_TIMESTAMP(),
                                 reward_holz_awarded = ?, reward_fell_awarded = ?, reward_metall_awarded = ?, reward_pigment_awarded = ?
                             WHERE solo_event_id = ? AND player_id = ?"
                        )->execute([
                            $passed ? 'completed' : 'failed',
                            $passed ? $event['reward_holz'] : 0,
                            $passed ? $event['reward_fell'] : 0,
                            $passed ? $event['reward_metall'] : 0,
                            $passed ? $event['reward_pigment'] : 0,
                            $event['id'], $playerId,
                        ]);

                        if ($passed) {
                            self::creditResource($pdo, (int) $playerId, 'holz', (int) $event['reward_holz']);
                            self::creditResource($pdo, (int) $playerId, 'fell', (int) $event['reward_fell']);
                            self::creditResource($pdo, (int) $playerId, 'metall', (int) $event['reward_metall']);
                            self::creditResource($pdo, (int) $playerId, 'pigment', (int) $event['reward_pigment']);
                            $pdo->prepare('UPDATE players SET completed_solo_lauf = 1 WHERE id = ?')->execute([$playerId]);
                        }
                    }

                    $pdo->prepare('UPDATE solo_events SET resolved = 1 WHERE id = ?')->execute([$event['id']]);
                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('perchten_solo_lauf_resolution')")->fetchColumn();
        }
    }

    private const EVENT_NAME_POOL = [
        'Adventmarkt-Umzug', 'Rauhnacht-Lauf', 'Dorfplatz-Auftritt', 'Nikolo-Begleitung',
        'Perchtenlauf am Marktplatz', 'Wintersonnenwend-Feier',
    ];

    private const SOLO_LAUF_NAME_POOL = [
        'Erster Schritt im Schnee', 'Allein durchs Dorf', 'Stiller Lauf vor der Rauhnacht',
        'Probelauf am Waldrand', 'Der erste eigene Auftritt',
    ];

    /**
     * Lazy wie ensureDailyQuests(): erzeugt neue Veranstaltungen nach Bedarf, ohne echten Cron
     * (gleiches "state() läuft bei jeder Anfrage"-Muster). Double-checked locking: der erste
     * (ungesperrte) COUNT ist der Normalfall (genug offene Veranstaltungen vorhanden) und spart
     * die GET_LOCK-Rundreise bei jeder einzelnen Anfrage; erst wenn er unter dem Zielwert liegt,
     * wird gesperrt und unter dem Lock nochmal nachgezählt (zwei parallele Anfragen dürfen nicht
     * doppelt auffüllen). auto_generated=1 unterscheidet diese Zeilen rein visuell im
     * Admin-Panel - Admin::createEvent/deleteEvent funktionieren unverändert auf denselben
     * Zeilen. Erzeugte Events sind IMMER regulär (season_id=NULL, is_finale=0) - keine
     * automatische Zuordnung zur laufenden Saison, das bleibt bewusst Admin-Sache.
     */
    public static function ensureOpenEvents(PDO $pdo): void
    {
        $targetCount = max(0, (int) GameConfig::get($pdo, 'EVENT_TARGET_OPEN_COUNT', 4));
        if ($targetCount === 0) {
            return;
        }

        $countStmt = $pdo->query('SELECT COUNT(*) FROM events WHERE resolved = 0 AND application_deadline > UTC_TIMESTAMP()');
        if ((int) $countStmt->fetchColumn() >= $targetCount) {
            return;
        }

        $pdo->query("SELECT GET_LOCK('perchten_event_admin_generation', 5)")->fetchColumn();
        try {
            $countStmt = $pdo->query('SELECT COUNT(*) FROM events WHERE resolved = 0 AND application_deadline > UTC_TIMESTAMP()');
            $missing = $targetCount - (int) $countStmt->fetchColumn();
            if ($missing <= 0) {
                return;
            }

            $deadlineHours = GameConfig::get($pdo, 'EVENT_DEADLINE_HOURS', 24) / self::gameSpeed();
            $slotHours = GameConfig::get($pdo, 'EVENT_SLOT_HOURS', 48) / self::gameSpeed();
            $creditsBase = (int) GameConfig::get($pdo, 'EVENT_REWARD_CREDITS_BASE', 80);
            $reputationBase = (int) GameConfig::get($pdo, 'EVENT_REWARD_REPUTATION_BASE', 15);

            // Zeitlich gestaffelt (jeweils ein weiteres Vielfaches des Offsets je neuer Zeile),
            // damit nicht alle zugleich ablaufen und im selben Moment wieder neu entstehen.
            for ($i = 0; $i < $missing; $i++) {
                $tier = random_int(1, 3);
                $name = self::EVENT_NAME_POOL[array_rand(self::EVENT_NAME_POOL)];
                $offset = $i + 1;

                $pdo->prepare(
                    'INSERT INTO events (name, tier, slot_at, application_deadline, min_members,
                     min_equipment_quality, max_winners, reward_credits, reward_reputation, auto_generated)
                     VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL ? SECOND, UTC_TIMESTAMP() + INTERVAL ? SECOND,
                     ?, ?, 1, ?, ?, 1)'
                )->execute([
                    $name, $tier,
                    (int) ($slotHours * 3600 * $offset), (int) ($deadlineHours * 3600 * $offset),
                    1, min(1, $tier - 1),
                    $creditsBase * $tier, $reputationBase * $tier,
                ]);
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('perchten_event_admin_generation')")->fetchColumn();
        }
    }

    /** Analog ensureOpenEvents(), aber für Solo-Läufe. min_equipment_quality bleibt immer 0
        (personalCraft() stellt für Einzelspieler ohnehin nur Qualität 1 her - siehe
        Admin::createSoloLauf()-Deckelung - automatisch erzeugte Läufe verlangen sicherheitshalber
        gar keine Mindestqualität, um niemanden unerreichbar auszusperren). */
    public static function ensureOpenSoloLaeufe(PDO $pdo): void
    {
        $targetCount = max(0, (int) GameConfig::get($pdo, 'SOLO_LAUF_TARGET_OPEN_COUNT', 3));
        if ($targetCount === 0) {
            return;
        }

        $countStmt = $pdo->query('SELECT COUNT(*) FROM solo_events WHERE resolved = 0 AND application_deadline > UTC_TIMESTAMP()');
        if ((int) $countStmt->fetchColumn() >= $targetCount) {
            return;
        }

        $pdo->query("SELECT GET_LOCK('perchten_solo_lauf_admin_generation', 5)")->fetchColumn();
        try {
            $countStmt = $pdo->query('SELECT COUNT(*) FROM solo_events WHERE resolved = 0 AND application_deadline > UTC_TIMESTAMP()');
            $missing = $targetCount - (int) $countStmt->fetchColumn();
            if ($missing <= 0) {
                return;
            }

            $deadlineHours = GameConfig::get($pdo, 'SOLO_LAUF_DEADLINE_HOURS', 6) / self::gameSpeed();
            $slotHours = GameConfig::get($pdo, 'SOLO_LAUF_SLOT_HOURS', 12) / self::gameSpeed();
            $rewardMaterial = (int) GameConfig::get($pdo, 'SOLO_LAUF_REWARD_MATERIAL', 15);

            for ($i = 0; $i < $missing; $i++) {
                $name = self::SOLO_LAUF_NAME_POOL[array_rand(self::SOLO_LAUF_NAME_POOL)];
                $offset = $i + 1;

                $pdo->prepare(
                    'INSERT INTO solo_events (name, slot_at, application_deadline, min_equipment_quality,
                     reward_holz, reward_fell, reward_metall, reward_pigment, auto_generated)
                     VALUES (?, UTC_TIMESTAMP() + INTERVAL ? SECOND, UTC_TIMESTAMP() + INTERVAL ? SECOND,
                     0, ?, ?, ?, ?, 1)'
                )->execute([
                    $name,
                    (int) ($slotHours * 3600 * $offset), (int) ($deadlineHours * 3600 * $offset),
                    $rewardMaterial, $rewardMaterial, $rewardMaterial, $rewardMaterial,
                ]);
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('perchten_solo_lauf_admin_generation')")->fetchColumn();
        }
    }

    /**
     * Wird vom Finale-Event einer Saison ausgelöst (resolveDueEvents()), läuft innerhalb
     * derselben GET_LOCK-Sperre - keine eigene Sperre nötig. Rangliste kommt aus den bereits
     * aufgelösten event_results der Saison, nicht aus clubs.reputation (das ist eine
     * Lifetime-Summe über alle Saisons).
     */
    private static function resolveSeason(PDO $pdo, int $seasonId): void
    {
        $pdo->beginTransaction();
        try {
            $seasonStmt = $pdo->prepare('SELECT * FROM seasons WHERE id = ? AND resolved = 0 FOR UPDATE');
            $seasonStmt->execute([$seasonId]);
            $season = $seasonStmt->fetch();
            if ($season === false) {
                $pdo->rollBack();
                return;
            }

            $rankStmt = $pdo->prepare(
                'SELECT er.club_id, SUM(er.reward_reputation_awarded) AS rep
                 FROM event_results er JOIN events e ON e.id = er.event_id
                 WHERE e.season_id = ? AND er.outcome = "won"
                 GROUP BY er.club_id ORDER BY rep DESC'
            );
            $rankStmt->execute([$seasonId]);
            $ranking = $rankStmt->fetchAll();

            $bonusCredits = [
                1 => (int) $season['bonus_credits_rank1'],
                2 => (int) $season['bonus_credits_rank2'],
                3 => (int) $season['bonus_credits_rank3'],
            ];
            $bonusRep = [
                1 => (int) $season['bonus_reputation_rank1'],
                2 => (int) $season['bonus_reputation_rank2'],
                3 => (int) $season['bonus_reputation_rank3'],
            ];

            foreach ($ranking as $i => $row) {
                $rank = $i + 1;
                $bc = $bonusCredits[$rank] ?? 0;
                $br = $bonusRep[$rank] ?? 0;

                $pdo->prepare(
                    'INSERT INTO season_results
                        (season_id, club_id, rank_position, reputation_earned, bonus_credits_awarded, bonus_reputation_awarded)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([$seasonId, $row['club_id'], $rank, (int) $row['rep'], $bc, $br]);

                if ($bc > 0 || $br > 0) {
                    $pdo->prepare('UPDATE clubs SET credits = credits + ?, reputation = reputation + ? WHERE id = ?')
                        ->execute([$bc, $br, $row['club_id']]);
                }
            }

            $pdo->prepare('UPDATE seasons SET resolved = 1 WHERE id = ?')->execute([$seasonId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Laufende Saison + Top-10-Rangliste für /api/state. Rangliste ist Lese-Snapshot aus
     * event_results, kein eigener Zähler - bei resolved Saisons gibt es keine mehr (null),
     * die eingefrorene Endrangliste liegt dann in season_results (aktuell nur Admin-seitig
     * relevant, kein Spieler-Endpunkt dafür vorgesehen).
     */
    private static function currentSeasonOverview(PDO $pdo, int $ownClubId): ?array
    {
        $stmt = $pdo->query('SELECT * FROM seasons WHERE resolved = 0 ORDER BY starts_at DESC LIMIT 1');
        $season = $stmt->fetch();
        if ($season === false) {
            return null;
        }

        $rankStmt = $pdo->prepare(
            'SELECT c.id AS club_id, c.name, COALESCE(SUM(er.reward_reputation_awarded), 0) AS rep
             FROM clubs c
             LEFT JOIN event_results er ON er.club_id = c.id AND er.outcome = "won"
                 AND er.event_id IN (SELECT id FROM events WHERE season_id = ?)
             GROUP BY c.id HAVING rep > 0 ORDER BY rep DESC LIMIT 10'
        );
        $rankStmt->execute([$season['id']]);
        $leaderboard = $rankStmt->fetchAll();

        $finaleStmt = $pdo->prepare('SELECT id, slot_at FROM events WHERE season_id = ? AND is_finale = 1 LIMIT 1');
        $finaleStmt->execute([$season['id']]);
        $finale = $finaleStmt->fetch();

        $ownRank = null;
        foreach ($leaderboard as $i => $row) {
            if ((int) $row['club_id'] === $ownClubId) {
                $ownRank = $i + 1;
                break;
            }
        }

        return [
            'id' => (int) $season['id'],
            'name' => $season['name'],
            'startsAt' => self::toEpoch($season['starts_at']),
            'endsAt' => $season['ends_at'] !== null ? self::toEpoch($season['ends_at']) : null,
            'finaleEventId' => $finale !== false ? (int) $finale['id'] : null,
            'finaleSlotAt' => $finale !== false ? self::toEpoch($finale['slot_at']) : null,
            'leaderboard' => array_values(array_map(fn ($r, $i) => [
                'rank' => $i + 1,
                'clubId' => (int) $r['club_id'],
                'name' => $r['name'],
                'reputation' => (int) $r['rep'],
            ], $leaderboard, array_keys($leaderboard))),
            'ownRank' => $ownRank,
        ];
    }

    /**
     * Dauerhafte Gesamt-Rangliste aller Vereine nach Lifetime-Reputation (clubs.reputation),
     * zusätzlich zur laufenden Saison-Rangliste (currentSeasonOverview(), die auf
     * Saison-Event-Ergebnissen basiert). Top 20 statt Top 10 - die Liste ändert sich seltener
     * als die laufende Saison, ein etwas großzügigerer Ausschnitt ist daher gerechtfertigt.
     */
    private static function allClubsRanking(PDO $pdo, int $ownClubId): array
    {
        $rankStmt = $pdo->query(
            'SELECT id AS club_id, name, reputation FROM clubs ORDER BY reputation DESC, id ASC LIMIT 20'
        );
        $ranking = $rankStmt->fetchAll();

        $ownRank = null;
        foreach ($ranking as $i => $row) {
            if ((int) $row['club_id'] === $ownClubId) {
                $ownRank = $i + 1;
                break;
            }
        }

        if ($ownRank === null) {
            $ownRepStmt = $pdo->prepare('SELECT reputation FROM clubs WHERE id = ?');
            $ownRepStmt->execute([$ownClubId]);
            $ownReputation = $ownRepStmt->fetchColumn();
            if ($ownReputation !== false) {
                $countStmt = $pdo->prepare('SELECT COUNT(*) FROM clubs WHERE reputation > ?');
                $countStmt->execute([(int) $ownReputation]);
                $ownRank = (int) $countStmt->fetchColumn() + 1;
            }
        }

        return [
            'ranking' => array_values(array_map(fn ($r, $i) => [
                'rank' => $i + 1,
                'clubId' => (int) $r['club_id'],
                'name' => $r['name'],
                'reputation' => (int) $r['reputation'],
            ], $ranking, array_keys($ranking))),
            'ownRank' => $ownRank,
        ];
    }

    public static function listOpenEvents(PDO $pdo): array
    {
        $stmt = $pdo->query(
            "SELECT * FROM events WHERE resolved = 0 AND application_deadline > UTC_TIMESTAMP() ORDER BY slot_at ASC"
        );

        return ['events' => array_map(fn ($e) => [
            'id' => (int) $e['id'],
            'name' => $e['name'],
            'tier' => (int) $e['tier'],
            'slotAt' => self::toEpoch($e['slot_at']),
            'applicationDeadline' => self::toEpoch($e['application_deadline']),
            'minMembers' => (int) $e['min_members'],
            'minEquipmentQuality' => (int) $e['min_equipment_quality'],
            'maxWinners' => (int) $e['max_winners'],
            'rewardCredits' => (int) $e['reward_credits'],
            'rewardReputation' => (int) $e['reward_reputation'],
            'rewardHolz' => (int) $e['reward_holz'],
            'rewardFell' => (int) $e['reward_fell'],
            'rewardMetall' => (int) $e['reward_metall'],
            'rewardPigment' => (int) $e['reward_pigment'],
        ], $stmt->fetchAll())];
    }

    public static function applyToEvent(PDO $pdo, int $obmannPlayerId, int $eventId, bool $usePreparationBoost = false): array
    {
        $pdo->beginTransaction();

        try {
            $club = self::lockOwnClub($pdo, $obmannPlayerId);

            $eventStmt = $pdo->prepare("SELECT * FROM events WHERE id = ? AND resolved = 0 FOR UPDATE");
            $eventStmt->execute([$eventId]);
            $event = $eventStmt->fetch();
            if ($event === false) {
                $pdo->rollBack();
                Response::error('Veranstaltung existiert nicht oder ist bereits entschieden', 404);
            }
            if ($event['application_deadline'] <= self::now()->format('Y-m-d H:i:s')) {
                $pdo->rollBack();
                Response::error('Bewerbungsfrist ist abgelaufen', 409);
            }

            // Platzhalter-Eignungsprüfung: genug verfügbare Mitglieder + mindestens ein
            // Ausrüstungsstück der geforderten Qualität im Verein vorhanden. Noch nicht
            // balanciert/verfeinert (z.B. Rollen-Mix), siehe Konzept-Offene-Punkte.
            $membersStmt = $pdo->prepare("SELECT COUNT(*) FROM club_members WHERE club_id = ? AND status = 'available'");
            $membersStmt->execute([$club['id']]);
            if ((int) $membersStmt->fetchColumn() < (int) $event['min_members']) {
                $pdo->rollBack();
                Response::error('Nicht genug verfügbare Mitglieder', 422);
            }

            $qualityStmt = $pdo->prepare('SELECT MAX(quality_level) FROM club_equipment WHERE club_id = ?');
            $qualityStmt->execute([$club['id']]);
            $bestQuality = (int) ($qualityStmt->fetchColumn() ?? 0);
            if ($bestQuality < (int) $event['min_equipment_quality']) {
                $pdo->rollBack();
                Response::error('Ausrüstung nicht hochwertig genug', 422);
            }

            // Vorbereitungs-Trank: Bestand VOR dem Bewerben prüfen, aber erst NACH erfolgreichem
            // INSERT verbrauchen - bei einer Doppelbewerbung (409, Rollback) soll der Trank nicht
            // verloren gehen.
            $preparationBonus = 0;
            if ($usePreparationBoost) {
                $invStmt = $pdo->prepare(
                    "SELECT quantity FROM club_inventory WHERE club_id = ? AND item_key = 'vorbereitungstrank' FOR UPDATE"
                );
                $invStmt->execute([$club['id']]);
                if ((int) ($invStmt->fetchColumn() ?: 0) < 1) {
                    $pdo->rollBack();
                    Response::error('Kein Vorbereitungs-Trank vorhanden', 422);
                }
                $preparationBonus = (int) GameConfig::get($pdo, 'EVENT_PREP_POTION_BONUS', self::EVENT_PREP_POTION_BONUS_DEFAULT);
            }

            try {
                $pdo->prepare('INSERT INTO event_applications (event_id, club_id, preparation_bonus) VALUES (?, ?, ?)')
                    ->execute([$eventId, $club['id'], $preparationBonus]);
            } catch (PDOException $e) {
                if ((int) $e->getCode() === 23000 || str_contains($e->getMessage(), '1062')) {
                    $pdo->rollBack();
                    Response::error('Verein hat sich bereits für diese Veranstaltung beworben', 409);
                }
                throw $e;
            }

            if ($usePreparationBoost) {
                $pdo->prepare(
                    "UPDATE club_inventory SET quantity = quantity - 1 WHERE club_id = ? AND item_key = 'vorbereitungstrank'"
                )->execute([$club['id']]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['status' => 'ok'];
    }

    // --- Vereins-Verbrauchsgegenstände (zwei feste, bewusst NICHT DB-katalogisierte Items) ------

    private const CONSUMABLE_CATALOG = [
        'eilauftrag' => ['name' => 'Eilauftrag', 'description' => 'Schließt den ältesten laufenden Werkstattauftrag sofort ab.', 'costCredits' => 70],
        'vorbereitungstrank' => ['name' => 'Vorbereitungs-Trank', 'description' => 'Einmaliger Vorbereitungs-Score-Bonus bei der nächsten Event-Bewerbung (muss beim Bewerben aktiv eingesetzt werden).', 'costCredits' => 90],
    ];

    public static function consumableCatalog(): array
    {
        return ['consumableCatalog' => array_map(
            fn ($key, $item) => ['itemKey' => $key] + $item,
            array_keys(self::CONSUMABLE_CATALOG), self::CONSUMABLE_CATALOG
        )];
    }

    public static function buyConsumable(PDO $pdo, int $obmannPlayerId, string $itemKey): array
    {
        if (!array_key_exists($itemKey, self::CONSUMABLE_CATALOG)) {
            Response::error('Unbekannter Gegenstand', 404);
        }

        $pdo->beginTransaction();
        try {
            $club = self::lockOwnClub($pdo, $obmannPlayerId);
            $club = self::advanceClub($pdo, $club);

            $cost = (int) self::CONSUMABLE_CATALOG[$itemKey]['costCredits'];
            if ($club['credits'] < $cost) {
                $pdo->rollBack();
                Response::error('Nicht genug Kasse', 422);
            }

            $pdo->prepare('UPDATE clubs SET credits = credits - ? WHERE id = ?')->execute([$cost, $club['id']]);
            $pdo->prepare(
                'INSERT INTO club_inventory (club_id, item_key, quantity) VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE quantity = quantity + 1'
            )->execute([$club['id'], $itemKey]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['status' => 'ok'];
    }

    /**
     * Schließt den ÄLTESTEN laufenden Werkstattauftrag sofort ab. Setzt finishes_at per SQL auf
     * UTC_TIMESTAMP() und ruft settleDueWorkshopOrders() direkt auf, statt auf die nächste
     * advanceClub()-Gelegenheit zu warten - der Aufruf soll SOFORT sichtbare Ausrüstung liefern.
     * Spätere Aufträge in der Kette verschieben sich NICHT nach vorne: ihre finishes_at wurden
     * beim Einreihen bereits relativ zum geplanten (nicht tatsächlichen) Abschluss des Vorgängers
     * berechnet und bleiben unverändert - bewusst die einfachere der beiden möglichen Antworten.
     */
    public static function useEilauftrag(PDO $pdo, int $obmannPlayerId): array
    {
        $pdo->beginTransaction();
        try {
            $club = self::lockOwnClub($pdo, $obmannPlayerId);

            $invStmt = $pdo->prepare(
                "SELECT quantity FROM club_inventory WHERE club_id = ? AND item_key = 'eilauftrag' FOR UPDATE"
            );
            $invStmt->execute([$club['id']]);
            if ((int) ($invStmt->fetchColumn() ?: 0) < 1) {
                $pdo->rollBack();
                Response::error('Kein Eilauftrag vorhanden', 422);
            }

            $orderStmt = $pdo->prepare('SELECT id FROM workshop_queue WHERE club_id = ? ORDER BY started_at ASC LIMIT 1 FOR UPDATE');
            $orderStmt->execute([$club['id']]);
            $orderId = $orderStmt->fetchColumn();
            if ($orderId === false) {
                $pdo->rollBack();
                Response::error('Kein laufender Werkstattauftrag', 404);
            }

            $pdo->prepare("UPDATE club_inventory SET quantity = quantity - 1 WHERE club_id = ? AND item_key = 'eilauftrag'")
                ->execute([$club['id']]);
            $pdo->prepare('UPDATE workshop_queue SET finishes_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$orderId]);
            self::settleDueWorkshopOrders($pdo, (int) $club['id']);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['status' => 'ok'];
    }

    // --- Solo-Lauf (harte Vorstufe vor dem Vereinsleben) ---------------------------------------

    public static function listOpenSoloLaeufe(PDO $pdo): array
    {
        $stmt = $pdo->query(
            'SELECT * FROM solo_events WHERE resolved = 0 AND application_deadline > UTC_TIMESTAMP() ORDER BY slot_at ASC'
        );

        return ['soloLaeufe' => array_map(fn ($e) => [
            'id' => (int) $e['id'],
            'name' => $e['name'],
            'slotAt' => self::toEpoch($e['slot_at']),
            'applicationDeadline' => self::toEpoch($e['application_deadline']),
            'minEquipmentQuality' => (int) $e['min_equipment_quality'],
            'rewardHolz' => (int) $e['reward_holz'],
            'rewardFell' => (int) $e['reward_fell'],
            'rewardMetall' => (int) $e['reward_metall'],
            'rewardPigment' => (int) $e['reward_pigment'],
        ], $stmt->fetchAll())];
    }

    /**
     * Keine Club-/Mitglieder-Prüfung (anders als applyToEvent) - rein individuell. Zusätzliche
     * Schutzschranken gegenüber dem Vereins-Vorbild: wer schon im Vereinsleben ist, bewirbt sich
     * hier nicht mehr (eigener Gate-Zweck erfüllt); wer schon bestanden hat, kann die Belohnung
     * nicht per Mehrfachanmeldung weiterfarmen; eine offene (pending) Bewerbung reicht, nach
     * einem gescheiterten Lauf darf erneut angetreten werden.
     */
    public static function applyToSoloLauf(PDO $pdo, int $playerId, int $soloEventId): array
    {
        $pdo->beginTransaction();

        try {
            $playerStmt = $pdo->prepare('SELECT completed_solo_lauf FROM players WHERE id = ? FOR UPDATE');
            $playerStmt->execute([$playerId]);
            $player = $playerStmt->fetch();
            if ($player === false) {
                $pdo->rollBack();
                Response::error('Spieler nicht gefunden', 404);
            }
            if ((bool) $player['completed_solo_lauf']) {
                $pdo->rollBack();
                Response::error('Du hast bereits einen Solo-Lauf bestanden', 409);
            }
            if (self::findClubAsObmann($pdo, $playerId) !== false || self::findMembership($pdo, $playerId) !== false) {
                $pdo->rollBack();
                Response::error('Du bist bereits im Vereinsleben - kein Solo-Lauf mehr nötig', 409);
            }

            $pendingStmt = $pdo->prepare("SELECT 1 FROM solo_event_applications WHERE player_id = ? AND status = 'pending'");
            $pendingStmt->execute([$playerId]);
            if ($pendingStmt->fetch() !== false) {
                $pdo->rollBack();
                Response::error('Du hast bereits eine offene Solo-Lauf-Anmeldung', 409);
            }

            $eventStmt = $pdo->prepare('SELECT * FROM solo_events WHERE id = ? AND resolved = 0 FOR UPDATE');
            $eventStmt->execute([$soloEventId]);
            $event = $eventStmt->fetch();
            if ($event === false) {
                $pdo->rollBack();
                Response::error('Solo-Lauf existiert nicht oder ist bereits entschieden', 404);
            }
            if ($event['application_deadline'] <= self::now()->format('Y-m-d H:i:s')) {
                $pdo->rollBack();
                Response::error('Bewerbungsfrist ist abgelaufen', 409);
            }

            $ownQuality = self::ownMaskeQuality($pdo, $playerId);
            if ($ownQuality < (int) $event['min_equipment_quality']) {
                $pdo->rollBack();
                Response::error('Ausrüstung nicht hochwertig genug', 422);
            }

            try {
                $pdo->prepare('INSERT INTO solo_event_applications (solo_event_id, player_id) VALUES (?, ?)')
                    ->execute([$soloEventId, $playerId]);
            } catch (PDOException $e) {
                if ((int) $e->getCode() === 23000 || str_contains($e->getMessage(), '1062')) {
                    $pdo->rollBack();
                    Response::error('Du hast dich bereits für diesen Solo-Lauf angemeldet', 409);
                }
                throw $e;
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['status' => 'ok'];
    }

    private static function soloLaufOverview(PDO $pdo, int $playerId, bool $completed): array
    {
        $pendingStmt = $pdo->prepare(
            "SELECT se.id, se.name, se.slot_at FROM solo_event_applications sea
             JOIN solo_events se ON se.id = sea.solo_event_id
             WHERE sea.player_id = ? AND sea.status = 'pending' LIMIT 1"
        );
        $pendingStmt->execute([$playerId]);
        $pending = $pendingStmt->fetch();

        return [
            'completed' => $completed,
            'pending' => $pending !== false ? [
                'soloEventId' => (int) $pending['id'],
                'name' => $pending['name'],
                'slotAt' => self::toEpoch($pending['slot_at']),
            ] : null,
            'open' => self::listOpenSoloLaeufe($pdo)['soloLaeufe'],
        ];
    }

    public static function equipmentCatalog(PDO $pdo): array
    {
        $stmt = $pdo->query(
            'SELECT el.*, et.name AS equipment_name, et.type AS equipment_kind
             FROM equipment_levels el JOIN equipment_types et ON et.id = el.equipment_type_id
             ORDER BY et.id ASC, el.quality_level ASC'
        );

        return ['equipmentCatalog' => array_map(fn ($e) => [
            'equipmentTypeId' => (int) $e['equipment_type_id'],
            'name' => $e['equipment_name'],
            'kind' => $e['equipment_kind'],
            'qualityLevel' => (int) $e['quality_level'],
            'costHolz' => (int) $e['cost_holz'],
            'costFell' => (int) $e['cost_fell'],
            'costMetall' => (int) $e['cost_metall'],
            'costPigment' => (int) $e['cost_pigment'],
            'craftSeconds' => (int) $e['craft_seconds'],
            'performanceValue' => (int) $e['performance_value'],
            'costCredits' => (int) $e['cost_credits'],
        ], $stmt->fetchAll())];
    }

    // --- Maske-Baukasten (rein kosmetisch - quality_level bleibt die einzige Mechanik-relevante
    // Größe für Leistungswert/Shop/Werkstatt/Veranstaltungs-Eignung) -----------------------------

    /**
     * Höchste eigene Maske-Qualität, egal ob noch unverbunden (player_equipment, vor dem Verein)
     * oder bereits im Verein der eigenen Mitgliedschaft zugewiesen (club_equipment) - Server-
     * Äquivalent zu bestMaskeQuality()+ownEquipment-Filter aus app.js, hier für die serverseitige
     * Validierung der Baukasten-Auswahl.
     */
    private static function ownMaskeQuality(PDO $pdo, int $playerId): int
    {
        $stmt = $pdo->prepare(
            'SELECT COALESCE(MAX(q), 0) AS best FROM (
                SELECT quality_level AS q FROM player_equipment
                    WHERE player_id = ? AND equipment_type_id IN (SELECT id FROM equipment_types WHERE type = "maske")
                UNION ALL
                SELECT ce.quality_level AS q FROM club_equipment ce
                    JOIN club_members cm ON cm.id = ce.assigned_member_id
                    WHERE cm.player_id = ? AND ce.equipment_type_id IN (SELECT id FROM equipment_types WHERE type = "maske")
            ) x'
        );
        $stmt->execute([$playerId, $playerId]);

        return (int) $stmt->fetch()['best'];
    }

    private static function maskVariantAllowed(PDO $pdo, string $slot, string $variantKey, int $ownQuality): bool
    {
        $stmt = $pdo->prepare('SELECT min_quality_level FROM mask_variants WHERE slot = ? AND variant_key = ?');
        $stmt->execute([$slot, $variantKey]);
        $minQuality = $stmt->fetchColumn();

        return $minQuality !== false && $ownQuality >= (int) $minQuality;
    }

    public static function maskVariantCatalog(PDO $pdo): array
    {
        $stmt = $pdo->query('SELECT * FROM mask_variants ORDER BY slot ASC, sort_order ASC');

        return ['maskVariants' => array_map(fn ($v) => [
            'id' => (int) $v['id'],
            'slot' => $v['slot'],
            'variantKey' => $v['variant_key'],
            'name' => $v['name'],
            'minQualityLevel' => (int) $v['min_quality_level'],
        ], $stmt->fetchAll())];
    }

    // --- Vereins-Kosmetik: Banner + Vereinsfarbe (rein kosmetisch, gleiche Haltung wie
    // mask_variants - nur per KAUF statt Qualitätsstufe freigeschaltet, einmal gekauft dauerhaft
    // besessen und frei wählbar) --------------------------------------------------------------

    public static function clubBannerCatalog(PDO $pdo): array
    {
        $stmt = $pdo->query('SELECT * FROM club_banners ORDER BY sort_order ASC');

        return ['clubBannerCatalog' => array_map(fn ($b) => [
            'bannerKey' => $b['banner_key'],
            'name' => $b['name'],
            'costCredits' => (int) $b['cost_credits'],
        ], $stmt->fetchAll())];
    }

    public static function buyClubBanner(PDO $pdo, int $obmannPlayerId, string $bannerKey): array
    {
        $pdo->beginTransaction();
        try {
            $club = self::lockOwnClub($pdo, $obmannPlayerId);
            $club = self::advanceClub($pdo, $club);

            $bannerStmt = $pdo->prepare('SELECT * FROM club_banners WHERE banner_key = ?');
            $bannerStmt->execute([$bannerKey]);
            $banner = $bannerStmt->fetch();
            if ($banner === false) {
                $pdo->rollBack();
                Response::error('Unbekanntes Banner', 404);
            }

            $cost = (int) $banner['cost_credits'];
            if ($club['credits'] < $cost) {
                $pdo->rollBack();
                Response::error('Nicht genug Kasse', 422);
            }

            try {
                $pdo->prepare('INSERT INTO club_owned_banners (club_id, banner_key) VALUES (?, ?)')
                    ->execute([$club['id'], $bannerKey]);
            } catch (PDOException $e) {
                if ((int) $e->getCode() === 23000 || str_contains($e->getMessage(), '1062')) {
                    $pdo->rollBack();
                    Response::error('Banner bereits besessen', 409);
                }
                throw $e;
            }

            $pdo->prepare('UPDATE clubs SET credits = credits - ? WHERE id = ?')->execute([$cost, $club['id']]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['status' => 'ok'];
    }

    /** bannerKey=null setzt kein Banner (Verein zeigt dann keines) - gleiches Muster wie
        setMaskVariant(). Validiert Besitz serverseitig, der Client-Picker zeigt nur Besessenes. */
    public static function setClubBanner(PDO $pdo, int $obmannPlayerId, ?string $bannerKey): array
    {
        $club = self::lockOwnClub($pdo, $obmannPlayerId);

        if ($bannerKey !== null) {
            $ownedStmt = $pdo->prepare('SELECT 1 FROM club_owned_banners WHERE club_id = ? AND banner_key = ?');
            $ownedStmt->execute([$club['id'], $bannerKey]);
            if ($ownedStmt->fetch() === false) {
                Response::error('Banner nicht gekauft', 403);
            }
        }

        $pdo->prepare('UPDATE clubs SET banner_key = ? WHERE id = ?')->execute([$bannerKey, $club['id']]);

        return ['status' => 'ok'];
    }

    /** Gleiche Validierung wie die bestehende Bemalungs-Farbe bei Masken-Varianten. */
    public static function setClubAccentColor(PDO $pdo, int $obmannPlayerId, ?string $color): array
    {
        $club = self::lockOwnClub($pdo, $obmannPlayerId);

        if ($color !== null && !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            Response::error('Ungültiges Farbformat', 422);
        }

        $pdo->prepare('UPDATE clubs SET accent_color = ? WHERE id = ?')->execute([$color, $club['id']]);

        return ['status' => 'ok'];
    }

    /** Alle Rang-/Lexikon-Stufen, aufsteigend nach min_reputation (bewusst kein separates
        sort_order - die Schwelle ist zugleich die Sortierung, siehe Migration 018). */
    private static function lexikonTiers(PDO $pdo): array
    {
        return $pdo->query('SELECT * FROM lexikon_entries ORDER BY min_reputation ASC')->fetchAll();
    }

    /** Name der höchsten erreichten Rang-Stufe - Migration 018 garantiert immer eine Zeile mit
        min_reputation=0, daher kann $tiers hier nicht leer sein. */
    private static function rankNameFor(array $tiers, int $reputation): string
    {
        $name = $tiers[0]['rank_name'] ?? 'Neuer Verein';
        foreach ($tiers as $tier) {
            if ($reputation >= (int) $tier['min_reputation']) {
                $name = $tier['rank_name'];
            }
        }

        return $name;
    }

    /** Gesperrte Stufen zeigen nur Titel/Rang/Schwelle als Teaser, nie den Textkörper - gleiche
        "Client nie vertrauen"-Haltung wie maskVariantAllowed(). */
    private static function lexikonOverview(array $tiers, int $reputation): array
    {
        return array_map(function ($t) use ($reputation) {
            $unlocked = $reputation >= (int) $t['min_reputation'];

            return [
                'id' => (int) $t['id'],
                'minReputation' => (int) $t['min_reputation'],
                'rankName' => $t['rank_name'],
                'title' => $t['title'],
                'unlocked' => $unlocked,
                'body' => $unlocked ? $t['body'] : null,
            ];
        }, $tiers);
    }

    /**
     * variantKey=null setzt den Slot auf "Legacy" zurück (heutiges Aussehen, kein Overlay).
     * Validiert slot + Katalog-Existenz + Qualitätsvoraussetzung serverseitig - der Client-
     * Picker zeigt zwar nur freigeschaltete Optionen, das ersetzt aber keine Server-Prüfung.
     */
    public static function setMaskVariant(PDO $pdo, int $playerId, string $slot, ?string $variantKey): array
    {
        if (!in_array($slot, ['horn', 'facepaint'], true)) {
            Response::error('Unbekannter Slot', 422);
        }

        if ($variantKey !== null) {
            $ownQuality = self::ownMaskeQuality($pdo, $playerId);
            $stmt = $pdo->prepare('SELECT 1 FROM mask_variants WHERE slot = ? AND variant_key = ?');
            $stmt->execute([$slot, $variantKey]);
            if ($stmt->fetch() === false) {
                Response::error('Unbekannte Variante', 404);
            }
            if (!self::maskVariantAllowed($pdo, $slot, $variantKey, $ownQuality)) {
                Response::error('Du besitzt keine ausreichende Maske-Qualität für diese Variante', 403);
            }
        }

        $column = $slot === 'horn' ? 'mask_horn_variant' : 'mask_facepaint_variant';
        $pdo->prepare("UPDATE players SET {$column} = ? WHERE id = ?")->execute([$variantKey, $playerId]);

        return ['status' => 'ok'];
    }

    // Grenzen für die freie Platzierung - großzügig genug zum frei Herumschieben/Drehen/Skalieren,
    // aber verhindert, dass ein manipulierter Client die Overlay-Grafik komplett aus dem
    // sichtbaren Bereich schiebt oder absurd groß/winzig macht.
    private const MASK_TRANSFORM_OFFSET_LIMIT = 150.0;
    private const MASK_TRANSFORM_SCALE_MIN = 0.5;
    private const MASK_TRANSFORM_SCALE_MAX = 2.0;

    /** Gemeinsame Zeilen-Zuordnung für player_mask_transforms, von maskTransformsForPlayer()
        (ein Spieler) UND maskTransformsForPlayers() (mehrere Mitglieder, siehe clubView()) genutzt. */
    private static function mapMaskTransformRow(array $t): array
    {
        return [
            'slot' => $t['slot'],
            'variantKey' => $t['variant_key'],
            'offsetX' => (float) $t['offset_x'],
            'offsetY' => (float) $t['offset_y'],
            'rotation' => (float) $t['rotation'],
            'scale' => (float) $t['scale'],
            'color' => $t['color'],
        ];
    }

    /** Eigene gespeicherte Platzierungen (alle slot/variant_key-Kombinationen, die der Spieler
        schon einmal verschoben/gedreht/skaliert hat) - Teil von state(), damit der Client beim
        Laden sofort weiß, wie er jede Variante zeichnen muss, ohne Zusatz-Request. */
    private static function maskTransformsForPlayer(PDO $pdo, int $playerId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM player_mask_transforms WHERE player_id = ?');
        $stmt->execute([$playerId]);

        return array_map(fn ($t) => self::mapMaskTransformRow($t), $stmt->fetchAll());
    }

    /** Gleiche Platzierungen wie maskTransformsForPlayer(), aber für mehrere Spieler auf einmal
        (ein IN(...)-Query statt einem Query pro Vereinsmitglied) - gruppiert nach player_id,
        damit clubView() jedem Mitglied direkt sein eigenes Array zuordnen kann. */
    private static function maskTransformsForPlayers(PDO $pdo, array $playerIds): array
    {
        if ($playerIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($playerIds), '?'));
        $stmt = $pdo->prepare("SELECT * FROM player_mask_transforms WHERE player_id IN ({$placeholders})");
        $stmt->execute($playerIds);

        $byPlayer = [];
        foreach ($stmt->fetchAll() as $t) {
            $byPlayer[(int) $t['player_id']][] = self::mapMaskTransformRow($t);
        }

        return $byPlayer;
    }

    /**
     * Speichert die freie Platzierung + (nur bei Bemalung) Farbe einer Variante für diesen
     * Spieler (pro slot+variantKey einzeln, siehe Migration 014) - UPSERT statt des sonst
     * üblichen rowExists()-vor-UPDATE-Musters, weil hier (anders als bei Admin::update*()) bewusst
     * sowohl "neu anlegen" als auch "überschreiben" im selben Aufruf gewollt sind, nicht nur
     * "vorhandene Zeile ändern".
     */
    public static function setMaskTransform(
        PDO $pdo, int $playerId, string $slot, string $variantKey,
        float $offsetX, float $offsetY, float $rotation, float $scale, ?string $color
    ): array {
        if (!in_array($slot, ['horn', 'facepaint'], true)) {
            Response::error('Unbekannter Slot', 422);
        }

        $ownQuality = self::ownMaskeQuality($pdo, $playerId);
        $stmt = $pdo->prepare('SELECT 1 FROM mask_variants WHERE slot = ? AND variant_key = ?');
        $stmt->execute([$slot, $variantKey]);
        if ($stmt->fetch() === false) {
            Response::error('Unbekannte Variante', 404);
        }
        if (!self::maskVariantAllowed($pdo, $slot, $variantKey, $ownQuality)) {
            Response::error('Du besitzt keine ausreichende Maske-Qualität für diese Variante', 403);
        }

        // Farbe gibt es bewusst nur für die Bemalung (Hörner bleiben in fester Holzfarbe) -
        // für den Hörner-Slot wird eine mitgeschickte Farbe stillschweigend ignoriert statt
        // einen Fehler zu werfen, einfacher für den Client als ein Sonderfall pro Slot.
        if ($color !== null) {
            if ($slot !== 'facepaint') {
                $color = null;
            } elseif (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                Response::error('Ungültiges Farbformat', 422);
            }
        }

        $limit = self::MASK_TRANSFORM_OFFSET_LIMIT;
        $offsetX = max(-$limit, min($limit, $offsetX));
        $offsetY = max(-$limit, min($limit, $offsetY));
        $rotation = max(-180.0, min(180.0, $rotation));
        $scale = max(self::MASK_TRANSFORM_SCALE_MIN, min(self::MASK_TRANSFORM_SCALE_MAX, $scale));

        $pdo->prepare(
            'INSERT INTO player_mask_transforms (player_id, slot, variant_key, offset_x, offset_y, rotation, scale, color)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE offset_x = VALUES(offset_x), offset_y = VALUES(offset_y),
                 rotation = VALUES(rotation), scale = VALUES(scale), color = VALUES(color)'
        )->execute([$playerId, $slot, $variantKey, $offsetX, $offsetY, $rotation, $scale, $color]);

        return ['status' => 'ok'];
    }

    /** Öffentliche Vereinsliste, für einen Spieler ohne eigenen Verein, zum Bewerben. */
    public static function listClubs(PDO $pdo): array
    {
        $stmt = $pdo->query(
            'SELECT c.id, c.name, c.level, c.reputation, c.banner_key, c.accent_color, COUNT(cm.id) AS member_count
             FROM clubs c LEFT JOIN club_members cm ON cm.club_id = c.id
             GROUP BY c.id ORDER BY c.reputation DESC'
        );
        $tiers = self::lexikonTiers($pdo);

        return ['clubs' => array_map(fn ($c) => [
            'id' => (int) $c['id'],
            'name' => $c['name'],
            'level' => (int) $c['level'],
            'reputation' => (int) $c['reputation'],
            'rankName' => self::rankNameFor($tiers, (int) $c['reputation']),
            'memberCount' => (int) $c['member_count'],
            'memberCap' => self::memberCap($pdo, (int) $c['level']),
            'bannerKey' => $c['banner_key'],
            'accentColor' => $c['accent_color'],
        ], $stmt->fetchAll())];
    }

    // --- Gesamtstatus für das Frontend ----------------------------------------

    public static function state(PDO $pdo, array $player): array
    {
        self::resolveDueEvents($pdo);
        self::resolveDueSoloLaeufe($pdo);
        self::ensureOpenEvents($pdo);
        self::ensureOpenSoloLaeufe($pdo);

        $playerId = (int) $player['id'];
        $ownMaskeQuality = self::ownMaskeQuality($pdo, $playerId);
        $clampMaskVariant = fn (?string $key, string $slot): ?string =>
            $key !== null && self::maskVariantAllowed($pdo, $slot, $key, $ownMaskeQuality) ? $key : null;
        $lexikonTiers = self::lexikonTiers($pdo);

        $result = [
            'player' => [
                'id' => $playerId, 'username' => $player['username'], 'gender' => $player['gender'],
                'maskHornVariant' => $clampMaskVariant($player['mask_horn_variant'], 'horn'),
                'maskFacepaintVariant' => $clampMaskVariant($player['mask_facepaint_variant'], 'facepaint'),
                'maskQuality' => $ownMaskeQuality,
            ],
            'maskVariants' => self::maskVariantCatalog($pdo)['maskVariants'],
            'maskTransforms' => self::maskTransformsForPlayer($pdo, $playerId),
            'openEvents' => self::listOpenEvents($pdo)['events'],
            'equipmentCatalog' => self::equipmentCatalog($pdo)['equipmentCatalog'],
            'consumableCatalog' => self::consumableCatalog()['consumableCatalog'],
            'clubBannerCatalog' => self::clubBannerCatalog($pdo)['clubBannerCatalog'],
            'announcements' => self::listActiveAnnouncements($pdo),
        ];

        $club = self::findClubAsObmann($pdo, $playerId);
        if ($club !== false) {
            $club = self::advanceClub($pdo, $club);
            $ownMembership = self::findMembership($pdo, $playerId);
            $rankName = self::rankNameFor($lexikonTiers, (int) $club['reputation']);

            $result['role'] = 'obmann';
            $result['club'] = self::clubView($pdo, $club, $rankName);
            $result['season'] = self::currentSeasonOverview($pdo, (int) $club['id']);
            $result['clubRanking'] = self::allClubsRanking($pdo, (int) $club['id']);
            $result['quests'] = self::dailyQuestsOverview($pdo, $playerId, true);
            $result['lexikon'] = self::lexikonOverview($lexikonTiers, (int) $club['reputation']);
            $result['applications'] = self::listApplications($pdo, $playerId)['applications'];
            $result['membership'] = $ownMembership !== false ? [
                'id' => (int) $ownMembership['id'],
                'role' => $ownMembership['role'],
                'permission' => $ownMembership['permission'],
                'level' => (int) $ownMembership['level'],
                'status' => $ownMembership['status'],
            ] : null;

            return $result;
        }

        $membership = self::findMembership($pdo, $playerId);
        if ($membership !== false) {
            $clubStmt = $pdo->prepare('SELECT * FROM clubs WHERE id = ?');
            $clubStmt->execute([$membership['club_id']]);
            $club = self::advanceClub($pdo, $clubStmt->fetch());
            $rankName = self::rankNameFor($lexikonTiers, (int) $club['reputation']);

            $result['role'] = 'mitglied';
            $result['membership'] = [
                'id' => (int) $membership['id'],
                'role' => $membership['role'],
                'permission' => $membership['permission'],
                'level' => (int) $membership['level'],
                'status' => $membership['status'],
            ];
            $result['club'] = self::clubView($pdo, $club, $rankName);
            $result['season'] = self::currentSeasonOverview($pdo, (int) $club['id']);
            $result['clubRanking'] = self::allClubsRanking($pdo, (int) $club['id']);
            $result['quests'] = self::dailyQuestsOverview($pdo, $playerId, true);
            $result['lexikon'] = self::lexikonOverview($lexikonTiers, (int) $club['reputation']);
            if ($membership['permission'] === 'kassier') {
                $result['applications'] = self::listApplications($pdo, $playerId)['applications'];
            }

            return $result;
        }

        $playerStmt = $pdo->prepare('SELECT * FROM players WHERE id = ?');
        $playerStmt->execute([$playerId]);
        $playerRow = $playerStmt->fetch();

        $equipmentStmt = $pdo->prepare(
            "SELECT pe.id, pe.equipment_type_id, pe.quality_level, pe.is_equipped, et.name, et.type FROM player_equipment pe
             JOIN equipment_types et ON et.id = pe.equipment_type_id
             WHERE pe.player_id = ?"
        );
        $equipmentStmt->execute([$playerId]);

        $result['role'] = null;
        $result['clubs'] = self::listClubs($pdo)['clubs'];
        $result['personal'] = [
            'holz' => (int) $playerRow['holz'],
            'fell' => (int) $playerRow['fell'],
            'metall' => (int) $playerRow['metall'],
            'pigment' => (int) $playerRow['pigment'],
            'equipment' => array_map(fn ($e) => [
                'id' => (int) $e['id'],
                'equipmentTypeId' => (int) $e['equipment_type_id'],
                'name' => $e['name'],
                'type' => $e['type'],
                'qualityLevel' => (int) $e['quality_level'],
                'isEquipped' => (bool) $e['is_equipped'],
            ], $equipmentStmt->fetchAll()),
            'hasMaskeAndFell' => self::hasOwnMaskeAndFell($pdo, $playerId),
            'completedSoloLauf' => (bool) $playerRow['completed_solo_lauf'],
        ];
        $result['season'] = self::currentSeasonOverview($pdo, 0);
        $result['quests'] = self::dailyQuestsOverview($pdo, $playerId, false);
        $result['lexikon'] = self::lexikonOverview($lexikonTiers, 0);
        $result['soloLauf'] = self::soloLaufOverview($pdo, $playerId, (bool) $playerRow['completed_solo_lauf']);

        return $result;
    }

    // --- Berichte (Urkunden-Feed: aufgelöste Vereins-Events, Saisons, eigene Solo-Läufe) --------

    /**
     * Reine Lesefunktion - rührt an keiner bestehenden Auflösungslogik (resolveDueEvents(),
     * resolveSeason(), resolveDueSoloLaeufe() bleiben unverändert). Bewusst NICHT Teil von
     * state() (das alle 25s gepollt wird) - wird nur beim Öffnen des Berichte-Tabs abgerufen.
     * Solo-Lauf-Historie bleibt persönlich (an playerId gebunden), nicht Vereinssache - auch nach
     * Vereinsbeitritt sieht nur der Spieler selbst seine eigenen vergangenen Solo-Läufe.
     */
    public static function berichte(PDO $pdo, int $playerId): array
    {
        $club = self::findClubAsObmann($pdo, $playerId);
        if ($club === false) {
            $membership = self::findMembership($pdo, $playerId);
            if ($membership !== false) {
                $clubStmt = $pdo->prepare('SELECT * FROM clubs WHERE id = ?');
                $clubStmt->execute([$membership['club_id']]);
                $club = $clubStmt->fetch();
            }
        }
        $clubId = $club !== false ? (int) $club['id'] : null;

        $entries = [];
        if ($clubId !== null) {
            $entries = array_merge($entries, self::clubEventReports($pdo, $clubId));
            $entries = array_merge($entries, self::clubSeasonReports($pdo, $clubId));
        }
        $entries = array_merge($entries, self::soloLaufReports($pdo, $playerId));

        usort($entries, fn ($a, $b) => $b['resolvedAt'] <=> $a['resolvedAt']);
        $entries = array_slice($entries, 0, 50);

        return ['berichte' => array_map(fn ($e) => $e + ['narrative' => self::berichtNarrative($e)], $entries)];
    }

    private static function clubEventReports(PDO $pdo, int $clubId): array
    {
        $stmt = $pdo->prepare(
            'SELECT er.id, er.outcome, er.resolved_at,
                    er.reward_credits_awarded, er.reward_reputation_awarded,
                    er.reward_holz_awarded, er.reward_fell_awarded, er.reward_metall_awarded, er.reward_pigment_awarded,
                    e.name AS event_name, e.tier, e.slot_at
             FROM event_results er JOIN events e ON e.id = er.event_id
             WHERE er.club_id = ? ORDER BY er.resolved_at DESC LIMIT 50'
        );
        $stmt->execute([$clubId]);

        return array_map(fn ($r) => [
            'kind' => 'club_event',
            'id' => (int) $r['id'],
            'resolvedAt' => self::toEpoch($r['resolved_at']),
            'title' => $r['event_name'],
            'outcome' => $r['outcome'],
            'tier' => (int) $r['tier'],
            'slotAt' => self::toEpoch($r['slot_at']),
            'rewardCredits' => (int) $r['reward_credits_awarded'],
            'rewardReputation' => (int) $r['reward_reputation_awarded'],
            'rewardHolz' => (int) $r['reward_holz_awarded'],
            'rewardFell' => (int) $r['reward_fell_awarded'],
            'rewardMetall' => (int) $r['reward_metall_awarded'],
            'rewardPigment' => (int) $r['reward_pigment_awarded'],
        ], $stmt->fetchAll());
    }

    private static function clubSeasonReports(PDO $pdo, int $clubId): array
    {
        $stmt = $pdo->prepare(
            'SELECT sr.id, sr.rank_position, sr.reputation_earned,
                    sr.bonus_credits_awarded, sr.bonus_reputation_awarded, sr.resolved_at,
                    s.name AS season_name
             FROM season_results sr JOIN seasons s ON s.id = sr.season_id
             WHERE sr.club_id = ? ORDER BY sr.resolved_at DESC LIMIT 50'
        );
        $stmt->execute([$clubId]);

        return array_map(fn ($r) => [
            'kind' => 'season',
            'id' => (int) $r['id'],
            'resolvedAt' => self::toEpoch($r['resolved_at']),
            'title' => $r['season_name'],
            'rankPosition' => (int) $r['rank_position'],
            'reputationEarned' => (int) $r['reputation_earned'],
            'bonusCredits' => (int) $r['bonus_credits_awarded'],
            'bonusReputation' => (int) $r['bonus_reputation_awarded'],
        ], $stmt->fetchAll());
    }

    private static function soloLaufReports(PDO $pdo, int $playerId): array
    {
        $stmt = $pdo->prepare(
            "SELECT sea.id, sea.status, sea.resolved_at,
                    sea.reward_holz_awarded, sea.reward_fell_awarded, sea.reward_metall_awarded, sea.reward_pigment_awarded,
                    se.name AS solo_event_name, se.slot_at
             FROM solo_event_applications sea JOIN solo_events se ON se.id = sea.solo_event_id
             WHERE sea.player_id = ? AND sea.status IN ('completed', 'failed') AND sea.resolved_at IS NOT NULL
             ORDER BY sea.resolved_at DESC LIMIT 50"
        );
        $stmt->execute([$playerId]);

        return array_map(fn ($r) => [
            'kind' => 'solo_lauf',
            'id' => (int) $r['id'],
            'resolvedAt' => self::toEpoch($r['resolved_at']),
            'title' => $r['solo_event_name'],
            'status' => $r['status'],
            'slotAt' => self::toEpoch($r['slot_at']),
            'rewardHolz' => (int) $r['reward_holz_awarded'],
            'rewardFell' => (int) $r['reward_fell_awarded'],
            'rewardMetall' => (int) $r['reward_metall_awarded'],
            'rewardPigment' => (int) $r['reward_pigment_awarded'],
        ], $stmt->fetchAll());
    }

    /**
     * Feste deutsche Textvorlagen statt KI-generierter Prosa (dieses Backend hat keine
     * LLM-Anbindung) - 3 Varianten je Art/Ausgang, deterministisch per id%3 gewählt, damit
     * derselbe Bericht bei jedem Abruf denselben Text liefert. Vereins-Events lösen per
     * Zufalls-Auslosung ZUR BEWERBUNGSFRIST auf (resolveDueEvents()), nicht durch einen
     * tatsächlichen Auftritt zum Termin - Formulierungen sprechen daher bewusst von
     * "ausgelost"/"Zuschlag", nie von "aufgetreten"/"verloren".
     */
    public static function berichtNarrative(array $entry): string
    {
        $pick = fn (array $templates) => $templates[$entry['id'] % count($templates)];
        $date = fn (int $epoch) => (new DateTimeImmutable('@' . $epoch))
            ->setTimezone(new DateTimeZone('Europe/Vienna'))->format('d.m.Y');

        if ($entry['kind'] === 'club_event') {
            $rewardParts = array_filter([
                $entry['rewardCredits'] > 0 ? $entry['rewardCredits'] . ' Kasse' : null,
                $entry['rewardReputation'] > 0 ? $entry['rewardReputation'] . ' Ansehen' : null,
                $entry['rewardHolz'] > 0 ? $entry['rewardHolz'] . ' Holz' : null,
                $entry['rewardFell'] > 0 ? $entry['rewardFell'] . ' Fell' : null,
                $entry['rewardMetall'] > 0 ? $entry['rewardMetall'] . ' Metall' : null,
                $entry['rewardPigment'] > 0 ? $entry['rewardPigment'] . ' Pigment' : null,
            ]);
            $rewardText = $rewardParts !== [] ? implode(', ', $rewardParts) : 'keine Belohnung';

            if ($entry['outcome'] === 'won') {
                return sprintf($pick([
                    'Bei der Auslosung um den Auftritt "%s" am %s fiel der Name des Vereins als Erster aus dem Lostopf. Die Nachricht machte noch am selben Abend die Runde durchs Dorf, und mancher Nachbar klopfte an, um sich zu erkundigen, wer da wohl auftreten werde. Für den Zuschlag gab es: %s.',
                    'Als am Vorabend der Auslosung die Fackeln im Wirtshaus noch brannten, ahnte noch niemand, dass der Verein den Zuschlag für "%s" am %s erhalten würde. Doch so geschah es - und mit dem Zuschlag kamen auch: %s.',
                    'Der Verein wurde für "%s" am %s ausgelost. Belohnt wurde das mit: %s. Die Masken warten nun schon auf ihren Auftritt.',
                ]), $entry['title'], $date($entry['slotAt']), $rewardText);
            }

            return sprintf($pick([
                'Bei der Auslosung um "%s" am %s ging der Verein leer aus. Der Lostopf entschied sich für einen anderen Bewerber - diesmal war es nicht das eigene Glück, das zählte.',
                'Die Bewerbung um "%s" am %s blieb ohne Zuschlag. Nicht jede Auslosung kann gewonnen werden, auch wenn die Masken bereitstanden.',
                'Für "%s" am %s wurde ein anderer Verein gezogen. Man nahm es mit der gebotenen Gelassenheit - der nächste Lostopf wartet schon.',
            ]), $entry['title'], $date($entry['slotAt']));
        }

        if ($entry['kind'] === 'season') {
            $rankText = match ($entry['rankPosition']) {
                1 => 'den ersten Platz',
                2 => 'den zweiten Platz',
                3 => 'den dritten Platz',
                default => "Platz {$entry['rankPosition']}",
            };
            $bonusParts = array_filter([
                $entry['bonusCredits'] > 0 ? $entry['bonusCredits'] . ' Kasse' : null,
                $entry['bonusReputation'] > 0 ? $entry['bonusReputation'] . ' Ansehen' : null,
            ]);
            $bonusText = $bonusParts !== [] ? implode(' und ', $bonusParts) . ' Bonus' : 'keinen Bonus';

            return sprintf($pick([
                'Mit dem Verklingen des letzten Hornrufs beim Saisonfinale war es entschieden: "%s" endete für den Verein auf %s, mit %d gesammeltem Ansehen aus den Auftritten dieser Saison. Dafür gab es %s.',
                'Die Saison "%s" ist Geschichte, eingefroren in der Endabrechnung: %s, %d Ansehen über alle Auftritte hinweg. Belohnt wurde das mit %s.',
                'Als die Saison "%s" zu Ende ging, stand der Verein auf %s - %d Ansehen hatte man sich über die Auftritte der Saison erspielt, honoriert mit %s.',
            ]), $entry['title'], $rankText, $entry['reputationEarned'], $bonusText);
        }

        // solo_lauf
        $rewardParts = array_filter([
            $entry['rewardHolz'] > 0 ? $entry['rewardHolz'] . ' Holz' : null,
            $entry['rewardFell'] > 0 ? $entry['rewardFell'] . ' Fell' : null,
            $entry['rewardMetall'] > 0 ? $entry['rewardMetall'] . ' Metall' : null,
            $entry['rewardPigment'] > 0 ? $entry['rewardPigment'] . ' Pigment' : null,
        ]);
        $rewardText = $rewardParts !== [] ? implode(', ', $rewardParts) : 'keine Belohnung';

        if ($entry['status'] === 'completed') {
            return sprintf($pick([
                'Allein zog man zu "%s" am %s - ohne Verein, ohne Begleitung, nur mit der eigenen Maske und dem eigenen Fell. Am Ende des Weges stand man noch aufrecht, ausgerüstet genug, um zu bestehen. Mitgebracht wurden: %s.',
                '"%s" am %s war ein Lauf ohne Zeugen außer dem eigenen Mut. Maske und Fell hielten, was sie versprachen - bestanden, mit %s im Gepäck.',
                '"%s" führte am %s in die Stille vor der Rauhnacht. Wer dort allein besteht, bringt mehr heim als Material: diesmal waren es %s.',
            ]), $entry['title'], $date($entry['slotAt']), $rewardText);
        }

        return sprintf($pick([
            'Der Versuch bei "%s" am %s blieb ohne Bestehen - als der Moment kam, reichte die eigene Ausrüstung nicht mehr aus. Ein Solo-Lauf ist eine harte Lehrmeisterin: nicht jeder erste Versuch gelingt.',
            '"%s" am %s endete ohne Bestehen. Maske oder Fell waren zum Stichtag nicht mehr vollständig beisammen - ein Rückschlag, kein Ende.',
            'Der Weg zu "%s" am %s wurde angetreten, aber nicht bestanden. Wer allein geht, trägt auch allein das Risiko.',
        ]), $entry['title'], $date($entry['slotAt']));
    }

    private static function clubView(PDO $pdo, array $club, string $rankName): array
    {
        $membersStmt = $pdo->prepare(
            'SELECT cm.*, p.username, p.gender, p.mask_horn_variant, p.mask_facepaint_variant
             FROM club_members cm
             JOIN players p ON p.id = cm.player_id
             WHERE cm.club_id = ? ORDER BY cm.joined_at ASC'
        );
        $membersStmt->execute([$club['id']]);
        $members = $membersStmt->fetchAll();
        $maskTransformsByPlayer = self::maskTransformsForPlayers($pdo, array_map(fn ($m) => (int) $m['player_id'], $members));

        $equipmentStmt = $pdo->prepare('SELECT * FROM club_equipment WHERE club_id = ? ORDER BY created_at ASC');
        $equipmentStmt->execute([$club['id']]);

        $workshopStmt = $pdo->prepare(
            'SELECT wq.*, et.name AS equipment_name FROM workshop_queue wq
             JOIN equipment_types et ON et.id = wq.equipment_type_id
             WHERE wq.club_id = ? ORDER BY wq.finishes_at ASC'
        );
        $workshopStmt->execute([$club['id']]);

        $trainingStmt = $pdo->prepare('SELECT * FROM training_queue WHERE club_id = ? ORDER BY finishes_at ASC');
        $trainingStmt->execute([$club['id']]);

        $inventoryStmt = $pdo->prepare('SELECT item_key, quantity FROM club_inventory WHERE club_id = ?');
        $inventoryStmt->execute([$club['id']]);
        $inventory = ['eilauftrag' => 0, 'vorbereitungstrank' => 0];
        foreach ($inventoryStmt->fetchAll() as $row) {
            $inventory[$row['item_key']] = (int) $row['quantity'];
        }

        $ownedBannersStmt = $pdo->prepare('SELECT banner_key FROM club_owned_banners WHERE club_id = ?');
        $ownedBannersStmt->execute([$club['id']]);
        $ownedBanners = $ownedBannersStmt->fetchAll(PDO::FETCH_COLUMN);

        return [
            'id' => (int) $club['id'],
            'name' => $club['name'],
            'level' => (int) $club['level'],
            'rankName' => $rankName,
            'memberCap' => self::memberCap($pdo, (int) $club['level']),
            'workshopLevel' => (int) $club['workshop_level'],
            'reputation' => (int) $club['reputation'],
            'credits' => (int) $club['credits'],
            'holz' => (int) $club['holz'],
            'fell' => (int) $club['fell'],
            'metall' => (int) $club['metall'],
            'pigment' => (int) $club['pigment'],
            'members' => array_map(fn ($m) => [
                'id' => (int) $m['id'],
                'username' => $m['username'],
                'role' => $m['role'],
                'permission' => $m['permission'],
                'level' => (int) $m['level'],
                'status' => $m['status'],
                'gender' => $m['gender'],
                'maskHornVariant' => $m['mask_horn_variant'],
                'maskFacepaintVariant' => $m['mask_facepaint_variant'],
                'maskTransforms' => $maskTransformsByPlayer[(int) $m['player_id']] ?? [],
            ], $members),
            'equipment' => array_map(fn ($e) => [
                'id' => (int) $e['id'],
                'equipmentTypeId' => (int) $e['equipment_type_id'],
                'qualityLevel' => (int) $e['quality_level'],
                'conditionPercent' => (int) $e['condition_percent'],
                'assignedMemberId' => $e['assigned_member_id'] !== null ? (int) $e['assigned_member_id'] : null,
            ], $equipmentStmt->fetchAll()),
            'workshopQueue' => array_map(fn ($w) => [
                'id' => (int) $w['id'],
                'equipmentName' => $w['equipment_name'],
                'qualityLevel' => (int) $w['quality_level'],
                'quantity' => (int) $w['quantity'],
                'finishesAt' => self::toEpoch($w['finishes_at']),
            ], $workshopStmt->fetchAll()),
            'trainingQueue' => array_map(fn ($t) => [
                'id' => (int) $t['id'],
                'memberId' => (int) $t['member_id'],
                'targetLevel' => (int) $t['target_level'],
                'finishesAt' => self::toEpoch($t['finishes_at']),
            ], $trainingStmt->fetchAll()),
            'inventory' => $inventory,
            'ownedBanners' => $ownedBanners,
            'bannerKey' => $club['banner_key'],
            'accentColor' => $club['accent_color'],
        ];
    }
}
