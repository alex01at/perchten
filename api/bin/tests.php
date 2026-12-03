<?php

declare(strict_types=1);

/**
 * Regressionstest gegen den LAUFENDEN lokalen Dev-Server (http://127.0.0.1:8199). Server MUSS
 * mit PHP_CLI_SERVER_WORKERS=4 (oder mehr) laufen, sonst bedient `php -S` Anfragen seriell und
 * jeder Race-Condition-Test bestünde automatisch, ohne dass ein Lock tatsächlich geprüft wird
 * (gleiche Lektion wie bei Starforge/Vector Trek).
 *
 * Aufruf: PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8199 -t public public/index.php &
 *         php bin/tests.php
 */

require __DIR__ . '/../src/Database.php';

const BASE_URL = 'http://127.0.0.1:8199';
$ADMIN_PASSWORD = (require __DIR__ . '/../config/config.php')['app']['admin_password'];

$pdo = Database::connection();
$createdDeviceIds = [];
$failures = 0;

function apiCall(string $method, string $path, ?array $body = null, ?string $token = null): array
{
    $ch = curl_init(BASE_URL . $path);
    $headers = ['Content-Type: application/json'];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['status' => $status, 'body' => json_decode($raw, true)];
}

function registerPlayer(array &$createdDeviceIds, string $prefix): array
{
    $deviceId = $prefix . '-' . bin2hex(random_bytes(4)) . '-' . time();
    $createdDeviceIds[] = $deviceId;
    $username = substr($prefix, 0, 14) . bin2hex(random_bytes(3));
    $res = apiCall('POST', '/api/register', ['deviceId' => $deviceId, 'username' => $username, 'gender' => 'weiblich']);
    if ($res['status'] !== 200) {
        throw new RuntimeException('Registrierung fehlgeschlagen: ' . json_encode($res));
    }

    return ['deviceId' => $deviceId, 'token' => $res['body']['token']];
}

function check(bool $condition, string $message): void
{
    global $failures;

    if ($condition) {
        echo "  OK   {$message}\n";
    } else {
        echo "  FAIL {$message}\n";
        $failures++;
    }
}

// Gibt einem Spieler direkt per DB eine einfache Maske+Fell UND den bestandenen Solo-Lauf - für
// Tests, die NICHT die Sammel-/Bastel-Schleife oder den Solo-Lauf selbst prüfen, sondern nur
// schnell einen vereinsreifen Spieler brauchen (beide haben ihren eigenen Test, siehe Test 2
// bzw. Test 2c/2d).
function giveStarterGear(PDO $pdo, string $deviceId): void
{
    $playerIdStmt = $pdo->prepare('SELECT id FROM players WHERE device_id = ?');
    $playerIdStmt->execute([$deviceId]);
    $playerId = (int) $playerIdStmt->fetchColumn();
    $pdo->prepare('INSERT INTO player_equipment (player_id, equipment_type_id, quality_level, is_equipped) VALUES (?, 1, 1, 1), (?, 2, 1, 1)')
        ->execute([$playerId, $playerId]);
    $pdo->prepare('UPDATE players SET completed_solo_lauf = 1 WHERE id = ?')->execute([$playerId]);
}

// --- Test 1: Registrierung + doppelte device_id abgelehnt ---

echo "Test 1: Registrierung / Account-Übernahme-Schutz\n";
$alex = registerPlayer($createdDeviceIds, 'alex');
check($alex['token'] !== null, 'Registrierung liefert Token');
$dupe = apiCall('POST', '/api/register', ['deviceId' => $alex['deviceId'], 'username' => 'zweitname', 'gender' => 'maennlich']);
check($dupe['status'] === 409, 'Erneute Registrierung derselben device_id abgelehnt (409)');

$badGender = apiCall('POST', '/api/register', ['deviceId' => 'bad-gender-' . bin2hex(random_bytes(4)), 'username' => 'xyz', 'gender' => 'ungültig']);
check($badGender['status'] === 422, 'Ungültiges Geschlecht abgelehnt (422)');

$alexState = apiCall('GET', '/api/state', null, $alex['token']);
check($alexState['body']['player']['gender'] === 'weiblich', 'state() liefert das gewählte Geschlecht');

// --- Test 2: Eigene Sammel-/Bastel-Schleife (Gate vor dem Vereinsleben) ---

echo "Test 2: Sammel-/Bastel-Schleife - Vereinsgründung erst mit eigener Maske+Fell möglich\n";
$blockedFound = apiCall('POST', '/api/club/found', ['name' => 'Zu früh'], $alex['token']);
check($blockedFound['status'] === 403, 'Vereinsgründung ohne Maske+Fell abgelehnt (403)');

// Holz kommt über das Zirbenholz-Minispiel (eigener Test 9), Fell über das Fell-striegeln-
// Minispiel (eigener Test 10), Metall über das Schmiede-Minispiel (eigener Test 11), Pigment
// über das Farben-Merkspiel (eigener Test 14) - kein Material hat mehr einen einfachen
// Klick-Sammler.
$gatherGone = apiCall('POST', '/api/personal/gather', ['material' => 'pigment'], $alex['token']);
check($gatherGone['status'] === 404, 'Einfacher Klick-Sammler-Endpunkt existiert nicht mehr (404)');

// Abklingzeit per DB überspringen statt in jedem Testlauf echt zu warten.
$pdo->prepare("UPDATE players SET last_gather_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR, holz = 100, fell = 100, metall = 100, pigment = 100
               WHERE device_id = ?")->execute([$alex['deviceId']]);

$craftMaske = apiCall('POST', '/api/personal/craft', ['equipmentTypeId' => 1], $alex['token']);
check($craftMaske['status'] === 200, 'Eigene Holzmaske gebastelt');
$craftFell = apiCall('POST', '/api/personal/craft', ['equipmentTypeId' => 2], $alex['token']);
check($craftFell['status'] === 200, 'Eigenes Fellgewand gebastelt');

$stateAfterCraft = apiCall('GET', '/api/state', null, $alex['token']);
check($stateAfterCraft['body']['personal']['hasMaskeAndFell'] === true, 'state() zeigt hasMaskeAndFell=true');

$blockedFoundNoSolo = apiCall('POST', '/api/club/found', ['name' => 'Immer noch zu früh'], $alex['token']);
check($blockedFoundNoSolo['status'] === 403, 'Vereinsgründung mit Maske+Fell aber ohne bestandenen Solo-Lauf weiterhin abgelehnt (403)');

// --- Test 2c: Solo-Lauf - deterministisches Bestehen + Nachprüfung bei Auflösung ---

echo "Test 2c: Solo-Lauf - Anmeldung, Bestehen, erneute Prüfung bei Auflösung\n";

$pdo->prepare(
    "INSERT INTO solo_events (name, slot_at, application_deadline, min_equipment_quality, reward_holz)
     VALUES ('Testlauf', UTC_TIMESTAMP() + INTERVAL 1 DAY, UTC_TIMESTAMP() + INTERVAL 1 HOUR, 1, 7)"
)->execute();
$soloEventId = (int) $pdo->lastInsertId();

$applySolo = apiCall('POST', '/api/solo-lauf/apply', ['soloEventId' => $soloEventId], $alex['token']);
check($applySolo['status'] === 200, 'Solo-Lauf-Anmeldung angenommen');

$dupSolo = apiCall('POST', '/api/solo-lauf/apply', ['soloEventId' => $soloEventId], $alex['token']);
check($dupSolo['status'] === 409, 'Doppelte Anmeldung zum selben Solo-Lauf abgelehnt (409)');

function holzOf(PDO $pdo, string $deviceId): int
{
    $stmt = $pdo->prepare('SELECT holz FROM players WHERE device_id = ?');
    $stmt->execute([$deviceId]);

    return (int) $stmt->fetchColumn();
}

$holzBeforeSolo = holzOf($pdo, $alex['deviceId']);

$pdo->prepare('UPDATE solo_events SET slot_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id = ?')->execute([$soloEventId]);
apiCall('GET', '/api/state', null, $alex['token']);

$soloResultStmt = $pdo->prepare(
    'SELECT status, reward_holz_awarded FROM solo_event_applications WHERE solo_event_id = ? AND player_id = (SELECT id FROM players WHERE device_id = ?)'
);
$soloResultStmt->execute([$soloEventId, $alex['deviceId']]);
$soloResult = $soloResultStmt->fetch(PDO::FETCH_ASSOC);
check($soloResult['status'] === 'completed', 'Solo-Lauf bestanden (deterministisch, kein Zufall)');
check((int) $soloResult['reward_holz_awarded'] === 7, 'Holz-Belohnung korrekt vermerkt');

$holzAfterSolo = holzOf($pdo, $alex['deviceId']);
check($holzAfterSolo === $holzBeforeSolo + 7, 'Holz-Belohnung tatsächlich gutgeschrieben');

$stateAfterSolo = apiCall('GET', '/api/state', null, $alex['token']);
check($stateAfterSolo['body']['personal']['completedSoloLauf'] === true, 'state() zeigt completedSoloLauf=true');

$retrySolo = apiCall('POST', '/api/solo-lauf/apply', ['soloEventId' => $soloEventId], $alex['token']);
check($retrySolo['status'] === 409, 'Erneute Solo-Lauf-Anmeldung nach bestandenem Solo-Lauf abgelehnt (409)');

// --- Test 2d: Solo-Lauf - Nachprüfung schlägt fehl, wenn Ausrüstung zwischenzeitlich fehlt ---

echo "Test 2d: Solo-Lauf - Ausrüstung bei Anmeldung vorhanden, bei Auflösung entfernt -> gescheitert\n";

$soloFailPlayer = registerPlayer($createdDeviceIds, 'solofail');
$pdo->prepare('UPDATE players SET last_gather_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR, holz = 100, fell = 100, metall = 100, pigment = 100 WHERE device_id = ?')
    ->execute([$soloFailPlayer['deviceId']]);
apiCall('POST', '/api/personal/craft', ['equipmentTypeId' => 1], $soloFailPlayer['token']);
apiCall('POST', '/api/personal/craft', ['equipmentTypeId' => 2], $soloFailPlayer['token']);

$pdo->prepare(
    "INSERT INTO solo_events (name, slot_at, application_deadline, min_equipment_quality)
     VALUES ('Testlauf 2', UTC_TIMESTAMP() + INTERVAL 1 DAY, UTC_TIMESTAMP() + INTERVAL 1 HOUR, 1)"
)->execute();
$soloEventId2 = (int) $pdo->lastInsertId();
$applySolo2 = apiCall('POST', '/api/solo-lauf/apply', ['soloEventId' => $soloEventId2], $soloFailPlayer['token']);
check($applySolo2['status'] === 200, 'Zweiter Spieler für Solo-Lauf angemeldet');

// Ausrüstung "verliert" sich zwischen Anmeldung und Termin (z.B. Admin-Eingriff) - die
// Nachprüfung bei der Auflösung muss das abfangen statt den Zustand bei der Anmeldung zu glauben.
$pdo->prepare('DELETE FROM player_equipment WHERE player_id = (SELECT id FROM players WHERE device_id = ?)')
    ->execute([$soloFailPlayer['deviceId']]);

$pdo->prepare('UPDATE solo_events SET slot_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id = ?')->execute([$soloEventId2]);
apiCall('GET', '/api/state', null, $soloFailPlayer['token']);

$soloResult2Stmt = $pdo->prepare(
    'SELECT status FROM solo_event_applications WHERE solo_event_id = ? AND player_id = (SELECT id FROM players WHERE device_id = ?)'
);
$soloResult2Stmt->execute([$soloEventId2, $soloFailPlayer['deviceId']]);
check($soloResult2Stmt->fetchColumn() === 'failed', 'Ohne Ausrüstung bei Auflösung: Solo-Lauf gescheitert (Nachprüfung griff)');

$soloFailCompletedStmt = $pdo->prepare('SELECT completed_solo_lauf FROM players WHERE device_id = ?');
$soloFailCompletedStmt->execute([$soloFailPlayer['deviceId']]);
check((int) $soloFailCompletedStmt->fetchColumn() === 0, 'completed_solo_lauf bleibt 0 nach gescheitertem Lauf');

// Nach einem gescheiterten Lauf darf bei einem frischen, offenen Lauf erneut angetreten werden.
$pdo->prepare(
    "INSERT INTO solo_events (name, slot_at, application_deadline, min_equipment_quality)
     VALUES ('Testlauf 3', UTC_TIMESTAMP() + INTERVAL 1 DAY, UTC_TIMESTAMP() + INTERVAL 1 HOUR, 0)"
)->execute();
$soloEventId3 = (int) $pdo->lastInsertId();
$retryAfterFail = apiCall('POST', '/api/solo-lauf/apply', ['soloEventId' => $soloEventId3], $soloFailPlayer['token']);
check($retryAfterFail['status'] === 200, 'Nach gescheitertem Lauf erneute Anmeldung bei frischem Lauf möglich');

// --- Test 2b: Vereinsgründung ---

echo "Test 2b: Vereinsgründung\n";
$found = apiCall('POST', '/api/club/found', ['name' => 'Perchtler Reinischkogel ' . bin2hex(random_bytes(2))], $alex['token']);
check($found['status'] === 200, 'Verein gegründet');
$clubId = $found['body']['clubId'] ?? null;

$foundAgain = apiCall('POST', '/api/club/found', ['name' => 'Zweitverein'], $alex['token']);
check($foundAgain['status'] === 409, 'Zweite Vereinsgründung durch denselben Spieler abgelehnt (409)');

$state = apiCall('GET', '/api/state', null, $alex['token']);
check($state['body']['role'] === 'obmann', 'state() zeigt Rolle "obmann"');
check($state['body']['club']['id'] === $clubId, 'state() zeigt den gegründeten Verein');
check(count($state['body']['club']['equipment']) === 2, 'Eigene Maske+Fell wurden in den Verein überführt');

// --- Test 3: Mitgliedsbewerbung + Annahme ---

echo "Test 3: Mitgliedsbewerbung + Annahme\n";
$lyra = registerPlayer($createdDeviceIds, 'lyra');
$blockedApply = apiCall('POST', '/api/club/apply', ['clubId' => $clubId, 'requestedRole' => 'treiber'], $lyra['token']);
check($blockedApply['status'] === 403, 'Bewerbung ohne eigene Maske+Fell abgelehnt (403)');
giveStarterGear($pdo, $lyra['deviceId']);

$apply = apiCall('POST', '/api/club/apply', [
    'clubId' => $clubId, 'requestedRole' => 'treiber',
], $lyra['token']);
check($apply['status'] === 200, 'Bewerbung eingereicht');

$applyTwice = apiCall('POST', '/api/club/apply', ['clubId' => $clubId, 'requestedRole' => 'treiber'], $lyra['token']);
check($applyTwice['status'] === 409, 'Zweite offene Bewerbung desselben Spielers abgelehnt (409)');

$applications = apiCall('GET', '/api/state', null, $alex['token']);
$applicationId = $applications['body']['applications'][0]['id'] ?? null;
check($applicationId !== null, 'Obmann sieht die offene Bewerbung inkl. Vorschau');

$decide = apiCall('POST', '/api/club/applications/decide', ['applicationId' => $applicationId, 'accept' => true], $alex['token']);
check($decide['status'] === 200 && $decide['body']['status'] === 'accepted', 'Bewerbung angenommen');

$lyraState = apiCall('GET', '/api/state', null, $lyra['token']);
check($lyraState['body']['role'] === 'mitglied', 'Lyra ist jetzt Mitglied');
check($lyraState['body']['membership']['role'] === 'treiber', 'Rolle "treiber" korrekt übernommen');

$lyraEquipCountStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM club_equipment ce JOIN club_members cm ON cm.id = ce.assigned_member_id
     WHERE cm.player_id = (SELECT id FROM players WHERE device_id = ?)'
);
$lyraEquipCountStmt->execute([$lyra['deviceId']]);
check((int) $lyraEquipCountStmt->fetchColumn() === 2, "Lyras eigene Maske+Fell wurden ihr im Verein zugewiesen");

$applyWhileMember = apiCall('POST', '/api/club/apply', ['clubId' => $clubId, 'requestedRole' => 'kappler'], $lyra['token']);
check($applyWhileMember['status'] === 409, 'Bewerbung als bereits aktives Mitglied abgelehnt (409)');

// --- Test 4: Mitglieder-Obergrenze ---

echo "Test 4: Mitglieder-Obergrenze (Level 1 -> Cap 4, Obmann zählt seit der 'vorsteher'-Zeile mit)\n";
$fillers = [];
$accepted = 2; // Obmann (vorsteher) + Lyra zählen schon
for ($i = 0; $i < 4; $i++) {
    $p = registerPlayer($createdDeviceIds, 'fill' . $i);
    $fillers[] = $p;
    giveStarterGear($pdo, $p['deviceId']);
    apiCall('POST', '/api/club/apply', ['clubId' => $clubId, 'requestedRole' => 'kappler'], $p['token']);
    $pending = apiCall('GET', '/api/state', null, $alex['token']);
    $appId = null;
    foreach ($pending['body']['applications'] as $a) {
        $appId = $a['id'];
    }
    $res = apiCall('POST', '/api/club/applications/decide', ['applicationId' => $appId, 'accept' => true], $alex['token']);
    if ($res['status'] === 200) {
        $accepted++;
    }
}
check($accepted === 4, "Verein hat genau 4 Mitglieder aufgenommen, Obmann inklusive (Cap erreicht, war: $accepted)");

// --- Test 5: Werkstatt - Kosten abbuchen, Material muss reichen ---

echo "Test 5: Werkstatt-Warteschlange\n";
// Startkasse ist 0 Material - direkt per DB aufstocken, um nicht Stunden Echtzeit abzuwarten.
$pdo->prepare('UPDATE clubs SET holz = 200, fell = 100, metall = 100, pigment = 100 WHERE id = ?')->execute([$clubId]);

$tooExpensive = apiCall('POST', '/api/workshop/queue', [
    'equipmentTypeId' => 1, 'qualityLevel' => 3, 'quantity' => 5,
], $alex['token']);
check($tooExpensive['status'] === 422, 'Werkstatt-Auftrag ohne genug Material abgelehnt (422)');

$queue = apiCall('POST', '/api/workshop/queue', [
    'equipmentTypeId' => 1, 'qualityLevel' => 1, 'quantity' => 2,
], $alex['token']);
check($queue['status'] === 200, 'Werkstatt-Auftrag (2x Holzmaske, einfach) eingereiht');

$afterQueue = apiCall('GET', '/api/state', null, $alex['token']);
check($afterQueue['body']['club']['holz'] === 160, 'Holz-Kosten korrekt abgebucht (200 - 2*20)');
check(count($afterQueue['body']['club']['workshopQueue']) === 1, 'Ein Werkstatt-Auftrag in der Warteschlange sichtbar');
$equipmentBeforeCraft = count($afterQueue['body']['club']['equipment']);

// Zeit per DB vorspulen statt Minuten echt zu warten.
$pdo->prepare('UPDATE workshop_queue SET started_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR, finishes_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE club_id = ?')
    ->execute([$clubId]);

$afterCraft = apiCall('GET', '/api/state', null, $alex['token']);
check(count($afterCraft['body']['club']['workshopQueue']) === 0, 'Werkstatt-Auftrag nach Fälligkeit aus der Warteschlange verschwunden');
// Vereinsbestand enthält zu diesem Zeitpunkt bereits die beim Gründen/Beitreten überführte
// eigene Vorstufen-Ausrüstung aller bisherigen Mitglieder - deshalb Delta statt fixer Zahl prüfen.
check(count($afterCraft['body']['club']['equipment']) === $equipmentBeforeCraft + 2, '2 neue Holzmasken zum Vereinsbestand hinzugekommen');

// --- Test 6: Training ---

echo "Test 6: Training\n";
$pdo->prepare('UPDATE clubs SET credits = 500 WHERE id = ?')->execute([$clubId]);
$memberIdStmt = $pdo->prepare('SELECT id FROM club_members WHERE player_id = (SELECT id FROM players WHERE device_id = ?)');
$memberIdStmt->execute([$lyra['deviceId']]);
$lyraMemberId = (int) $memberIdStmt->fetchColumn();

$train = apiCall('POST', '/api/training/queue', ['memberId' => $lyraMemberId], $alex['token']);
check($train['status'] === 200, 'Training eingereiht');

$trainAgain = apiCall('POST', '/api/training/queue', ['memberId' => $lyraMemberId], $alex['token']);
check($trainAgain['status'] === 409, 'Zweites Training für dasselbe Mitglied während des ersten abgelehnt (409)');

$pdo->prepare('UPDATE training_queue SET finishes_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE member_id = ?')
    ->execute([$lyraMemberId]);
apiCall('GET', '/api/state', null, $alex['token']);

$memberLevelStmt = $pdo->prepare('SELECT level, status FROM club_members WHERE id = ?');
$memberLevelStmt->execute([$lyraMemberId]);
$memberRow = $memberLevelStmt->fetch(PDO::FETCH_ASSOC);
check((int) $memberRow['level'] === 2, 'Mitglied nach Training auf Level 2');
check($memberRow['status'] === 'available', 'Mitglied nach Training wieder verfügbar');

// --- Test 7: fremder Verein wird abgelehnt (403) ---

echo "Test 7: Fremdzugriff abgelehnt\n";
$bob = registerPlayer($createdDeviceIds, 'bob');
giveStarterGear($pdo, $bob['deviceId']);
apiCall('POST', '/api/club/found', ['name' => 'Bobs Verein ' . bin2hex(random_bytes(2))], $bob['token']);
$foreignDecide = apiCall('POST', '/api/club/applications/decide', ['applicationId' => 999999, 'accept' => true], $bob['token']);
check($foreignDecide['status'] === 404, 'Nicht existierende/fremde Bewerbung abgelehnt (404, nicht 200)');

// --- Test 8: Veranstaltung - Bewerbung + Zufallsauslosung ---

echo "Test 8: Veranstaltung - Bewerbung + Auslosung (genau 1 Gewinner von 2 Bewerbern)\n";
$pdo->prepare(
    "INSERT INTO events (name, tier, slot_at, application_deadline, min_members, min_equipment_quality, max_winners, reward_credits, reward_reputation, reward_holz)
     VALUES ('Testumzug', 1, UTC_TIMESTAMP() + INTERVAL 1 DAY, UTC_TIMESTAMP() + INTERVAL 1 MINUTE, 1, 1, 1, 100, 10, 8)"
)->execute();
$eventId = (int) $pdo->lastInsertId();

$holzBeforeStmt = $pdo->prepare('SELECT id, holz FROM clubs');
$holzBeforeStmt->execute();
$holzBefore = [];
foreach ($holzBeforeStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $holzBefore[(int) $row['id']] = (int) $row['holz'];
}

// Alex' Verein erfüllt die Anforderungen (Mitglieder + Holzmaske Q1 aus Test 5).
$applyEvent1 = apiCall('POST', '/api/events/apply', ['eventId' => $eventId], $alex['token']);
check($applyEvent1['status'] === 200, 'Alex\' Verein bewirbt sich erfolgreich für die Veranstaltung');

// Bobs Verein braucht ausreichend Ausrüstungsqualität, sonst scheitert die Bewerbung schon an
// der Eignungsprüfung, nicht an der Auslosung - Mitglieder sind bereits durch Bobs eigenen
// "vorsteher"-Eintrag (seit der Obmann-Avatar-Ausrüstung automatisch angelegt) gedeckt.
$bobClubStmt = $pdo->prepare('SELECT id FROM clubs WHERE obmann_player_id = (SELECT id FROM players WHERE device_id = ?)');
$bobClubStmt->execute([$bob['deviceId']]);
$bobClubId = (int) $bobClubStmt->fetchColumn();
$pdo->prepare('INSERT INTO club_equipment (club_id, equipment_type_id, quality_level) VALUES (?, 1, 1)')->execute([$bobClubId]);

$applyEvent2 = apiCall('POST', '/api/events/apply', ['eventId' => $eventId], $bob['token']);
check($applyEvent2['status'] === 200, 'Bobs Verein bewirbt sich ebenfalls erfolgreich');

$duplicateApply = apiCall('POST', '/api/events/apply', ['eventId' => $eventId], $alex['token']);
check($duplicateApply['status'] === 409, 'Doppelte Bewerbung desselben Vereins für dieselbe Veranstaltung abgelehnt (409)');

// Bewerbungsfrist per DB in die Vergangenheit vorspulen, dann resolveDueEvents() über einen
// state()-Aufruf anstoßen (läuft am Anfang jeder authentifizierten Anfrage).
$pdo->prepare('UPDATE events SET application_deadline = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id = ?')->execute([$eventId]);
apiCall('GET', '/api/state', null, $alex['token']);

$resultsStmt = $pdo->prepare('SELECT club_id, outcome FROM event_results WHERE event_id = ?');
$resultsStmt->execute([$eventId]);
$results = $resultsStmt->fetchAll(PDO::FETCH_ASSOC);
$winners = array_filter($results, fn ($r) => $r['outcome'] === 'won');
check(count($results) === 2, 'Für beide Bewerber ein Ergebnis erzeugt');
check(count($winners) === 1, 'Genau ein Gewinner ausgelost (max_winners=1 bei 2 Bewerbern)');

$winnerClubId = array_values($winners)[0]['club_id'] ?? null;
$winnerCreditsStmt = $pdo->prepare('SELECT credits, reputation, holz FROM clubs WHERE id = ?');
$winnerCreditsStmt->execute([$winnerClubId]);
$winnerClub = $winnerCreditsStmt->fetch(PDO::FETCH_ASSOC);
check((int) $winnerClub['reputation'] === 10, 'Gewinner-Verein hat die Ansehen-Belohnung gutgeschrieben');
check((int) $winnerClub['holz'] === $holzBefore[$winnerClubId] + 8, 'Gewinner-Verein hat zusätzlich 8 Holz als Rohstoff-Belohnung erhalten');

$eventResolvedStmt = $pdo->prepare('SELECT resolved FROM events WHERE id = ?');
$eventResolvedStmt->execute([$eventId]);
check((int) $eventResolvedStmt->fetchColumn() === 1, 'Veranstaltung ist jetzt als aufgelöst markiert');

// --- Test 8b: Gewichtete Auslosung bevorzugt besser vorbereitete Vereine statistisch ---

echo "Test 8b: Gewichtete Auslosung - statistische Verzerrung + reine Funktion\n";

require_once __DIR__ . '/../src/GameEngine.php';

$iterations = 2000;
$strongWins = 0;
for ($i = 0; $i < $iterations; $i++) {
    $winners = GameEngine::weightedWinnerSelection([101 => 300.0, 102 => 100.0], 1);
    if ($winners[0] === 101) $strongWins++;
}
$strongWinRate = $strongWins / $iterations;
check($strongWinRate > 0.65, 'Stark vorbereiteter Verein gewinnt deutlich häufiger (beobachtet: ' . round($strongWinRate * 100) . '%, erwartet ~75%)');
check($strongWinRate < 0.95, 'Schwächerer Verein hat weiterhin eine echte Chance (keine deterministische Auslosung)');

$winnersOfThree = GameEngine::weightedWinnerSelection([1 => 50.0, 2 => 50.0, 3 => 50.0], 2);
check(count($winnersOfThree) === 2, 'Bei 3 gleich gewichteten Bewerbern und 2 Plätzen werden genau 2 Gewinner gezogen');
check(count(array_unique($winnersOfThree)) === 2, 'Keine Doppelziehung desselben Vereins (ohne Zurücklegen)');

// --- Test 9: Zirbenholz-spalten-Minispiel ---

echo "Test 9: Zirbenholz-spalten-Minispiel\n";
$holzi = registerPlayer($createdDeviceIds, 'holzi');

$swingWithoutRound = apiCall('POST', '/api/personal/chop/swing', [], $holzi['token']);
check($swingWithoutRound['status'] === 409, 'Schlag ohne aktive Runde abgelehnt (409)');

$start1 = apiCall('POST', '/api/personal/chop/start', [], $holzi['token']);
check($start1['status'] === 200, 'Runde gestartet');

// Elapsed = 0 per DB erzwingen -> Pendel exakt in der Mitte -> garantiert "perfekt".
$pdo->prepare('UPDATE players SET chop_round_started_at = ? WHERE device_id = ?')
    ->execute([microtime(true), $holzi['deviceId']]);
$swing1 = apiCall('POST', '/api/personal/chop/swing', [], $holzi['token']);
check($swing1['status'] === 200 && $swing1['body']['zone'] === 'perfekt' && $swing1['body']['reward'] === 5,
    'Schlag bei Elapsed=0 ergibt "perfekt" (+5 Holz)');

// Elapsed = period/4 per DB erzwingen -> Pendel ganz am Rand (Position 100) -> "verfehlt".
$periodQuarter = 1.6 / 4;
$pdo->prepare('UPDATE players SET chop_round_started_at = ? WHERE device_id = ?')
    ->execute([microtime(true) - $periodQuarter, $holzi['deviceId']]);
$swing2 = apiCall('POST', '/api/personal/chop/swing', [], $holzi['token']);
check($swing2['status'] === 200 && $swing2['body']['zone'] === 'verfehlt' && $swing2['body']['reward'] === 0,
    'Schlag bei Elapsed=Periode/4 ergibt "verfehlt" (+0 Holz)');

$swing3 = apiCall('POST', '/api/personal/chop/swing', [], $holzi['token']);
check($swing3['status'] === 200 && $swing3['body']['roundOver'] === true, 'Dritter Schlag beendet die Runde');

$swing4 = apiCall('POST', '/api/personal/chop/swing', [], $holzi['token']);
check($swing4['status'] === 409, 'Vierter Schlag ohne neue Runde abgelehnt (409)');

// Latenz-Kompensation: der Client meldet seine eigene, lokal gemessene verstrichene Zeit mit
// (auf einem echten Handy liegen 100-300ms Netzwerk-Laufzeit zwischen Antippen und Server-
// Antwort, ohne Kompensation wäre der Treffer bei einem nur ~50ms breiten "perfekt"-Fenster
// praktisch reiner Zufall - von einem Tester so gemeldet). Server vertraut dem Client-Wert nur
// innerhalb von ±0.35s um seine eigene Messung.
$pdo->prepare('UPDATE players SET last_chop_round_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE device_id = ?')->execute([$holzi['deviceId']]);
apiCall('POST', '/api/personal/chop/start', [], $holzi['token']);
// Server misst 0.3s seit Rundenstart (wäre unkompensiert "verfehlt", da außerhalb der 45%-Zone),
// Client meldet 0 (will exakt die Mitte getroffen haben) - Differenz 0.3s liegt INNERHALB der
// Toleranz (0.35s) und wird deshalb voll vertraut.
$pdo->prepare('UPDATE players SET chop_round_started_at = ? WHERE device_id = ?')
    ->execute([microtime(true) - 0.3, $holzi['deviceId']]);
$swingCompensated = apiCall('POST', '/api/personal/chop/swing', ['clientElapsedSeconds' => 0], $holzi['token']);
check($swingCompensated['status'] === 200 && $swingCompensated['body']['zone'] === 'perfekt',
    'Client-Zeitangabe innerhalb der Toleranz (0.3s) wird voll übernommen -> "perfekt"');

$pdo->prepare('UPDATE players SET last_chop_round_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE device_id = ?')->execute([$holzi['deviceId']]);
apiCall('POST', '/api/personal/chop/start', [], $holzi['token']);
// Dieselbe Server-Elapsed (0.3s) OHNE Client-Angabe -> keine Kompensation -> "verfehlt".
$pdo->prepare('UPDATE players SET chop_round_started_at = ? WHERE device_id = ?')
    ->execute([microtime(true) - 0.3, $holzi['deviceId']]);
$swingUncompensated = apiCall('POST', '/api/personal/chop/swing', [], $holzi['token']);
check($swingUncompensated['status'] === 200 && $swingUncompensated['body']['zone'] === 'verfehlt',
    'Dieselbe Situation ohne Client-Zeitangabe bleibt "verfehlt" (keine Kompensation)');

$pdo->prepare('UPDATE players SET last_chop_round_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE device_id = ?')->execute([$holzi['deviceId']]);
apiCall('POST', '/api/personal/chop/start', [], $holzi['token']);
// Server misst 1.0s, Client behauptet 0 (Differenz 1.0s, WEIT außerhalb der 0.35s-Toleranz) ->
// wird auf den Toleranzrand gekappt (effektiv 1.0 - 0.35 = 0.65s), nicht blind übernommen -
// sonst könnte ein manipulierter Client immer "perfekt" melden.
$pdo->prepare('UPDATE players SET chop_round_started_at = ? WHERE device_id = ?')
    ->execute([microtime(true) - 1.0, $holzi['deviceId']]);
$swingClamped = apiCall('POST', '/api/personal/chop/swing', ['clientElapsedSeconds' => 0], $holzi['token']);
check($swingClamped['status'] === 200 && $swingClamped['body']['zone'] === 'gut',
    'Unplausible Client-Zeitangabe (1.0s Differenz) wird auf die Toleranzgrenze gekappt, nicht blind übernommen');

// Abklingzeit-Start per DB auf "gerade eben" setzen statt von der echten Laufzeit der
// vorherigen curl-Aufrufe abhängig zu sein (sonst flaky, je nach Server-Last).
$pdo->prepare('UPDATE players SET last_chop_round_at = UTC_TIMESTAMP() WHERE device_id = ?')->execute([$holzi['deviceId']]);
$startTooSoon = apiCall('POST', '/api/personal/chop/start', [], $holzi['token']);
check($startTooSoon['status'] === 429, 'Neue Runde während Abklingzeit abgelehnt (429)');

$holziState = apiCall('GET', '/api/state', null, $holzi['token']);
check($holziState['body']['personal']['holz'] === 12, 'Perfekter Treffer (5) + kompensierter Treffer (5) + gekappter Treffer (2) = 12 Holz gesamt');

// --- Test 10: Fell-striegeln-Minispiel ---

echo "Test 10: Fell-striegeln-Minispiel\n";
$resi = registerPlayer($createdDeviceIds, 'resi');

$finishWithoutRound = apiCall('POST', '/api/personal/fell/finish', ['spotsCleared' => 3], $resi['token']);
check($finishWithoutRound['status'] === 409, 'Abschluss ohne aktive Runde abgelehnt (409)');

$fellStart1 = apiCall('POST', '/api/personal/fell/start', [], $resi['token']);
check($fellStart1['status'] === 200 && $fellStart1['body']['spotsTotal'] === 7, 'Fell-Runde gestartet (7 Flecken)');

$invalidCount = apiCall('POST', '/api/personal/fell/finish', ['spotsCleared' => 9], $resi['token']);
check($invalidCount['status'] === 422, 'Ungültige Fleckenzahl (>7) abgelehnt (422)');

$fellFinish1 = apiCall('POST', '/api/personal/fell/finish', ['spotsCleared' => 7], $resi['token']);
check($fellFinish1['status'] === 200 && $fellFinish1['body']['bonusApplied'] === true && $fellFinish1['body']['reward'] === 26,
    'Alle 7 Flecken innerhalb der Zeit ergibt Bonus (7*3=21 + aufgerundete 20% (5) = 26 Fell)');

$pdo->prepare('UPDATE players SET last_fell_round_at = UTC_TIMESTAMP() WHERE device_id = ?')->execute([$resi['deviceId']]);
$fellStartTooSoon = apiCall('POST', '/api/personal/fell/start', [], $resi['token']);
check($fellStartTooSoon['status'] === 429, 'Neue Fell-Runde während Abklingzeit abgelehnt (429)');

// Rundenstart per DB weit in die Vergangenheit setzen -> außerhalb von Dauer+Gnadenfrist -> kein
// Bonus mehr, auch nicht bei vollständiger Zahl.
$pdo->prepare('UPDATE players SET fell_round_started_at = ?, last_fell_round_at = NULL WHERE device_id = ?')
    ->execute([microtime(true) - 999, $resi['deviceId']]);
$fellFinishLate = apiCall('POST', '/api/personal/fell/finish', ['spotsCleared' => 7], $resi['token']);
check($fellFinishLate['status'] === 200 && $fellFinishLate['body']['bonusApplied'] === false && $fellFinishLate['body']['reward'] === 21,
    'Abschluss weit nach Rundenende bekommt keinen Bonus mehr (nur 7*3=21 Fell)');

$resiState = apiCall('GET', '/api/state', null, $resi['token']);
check($resiState['body']['personal']['fell'] === 47, 'Beide Fell-Runden zusammen gutgeschrieben (26+21=47 Fell)');

// --- Test 11: "In der Schmiede"-Minispiel ---

echo "Test 11: In der Schmiede-Minispiel\n";
$schmid = registerPlayer($createdDeviceIds, 'schmid');

$hammerWithoutRound = apiCall('POST', '/api/personal/forge/hammer', [], $schmid['token']);
check($hammerWithoutRound['status'] === 409, 'Hammerschlag ohne aktive Runde abgelehnt (409)');
$bellowsWithoutRound = apiCall('POST', '/api/personal/forge/bellows', [], $schmid['token']);
check($bellowsWithoutRound['status'] === 409, 'Blasebalg ohne aktive Runde abgelehnt (409)');

$forgeStart = apiCall('POST', '/api/personal/forge/start', [], $schmid['token']);
check($forgeStart['status'] === 200 && $forgeStart['body']['targetMetall'] === 30, 'Schmiede-Runde gestartet (Ziel 30 Metall)');

$hammerCold = apiCall('POST', '/api/personal/forge/hammer', [], $schmid['token']);
check($hammerCold['status'] === 200 && $hammerCold['body']['zone'] === 'zu_kalt' && $hammerCold['body']['reward'] === 0,
    'Schlag direkt nach Rundenstart (Hitze 0) ergibt "zu_kalt" (+0 Metall)');

// Hitze per DB auf den optimalen Bereich setzen (einfacher als N echte Blasebalg-Aufrufe).
$pdo->prepare('UPDATE players SET forge_heat = 75, forge_heat_updated_at = ? WHERE device_id = ?')
    ->execute([microtime(true), $schmid['deviceId']]);
$hammerGood = apiCall('POST', '/api/personal/forge/hammer', [], $schmid['token']);
check($hammerGood['status'] === 200 && $hammerGood['body']['zone'] === 'gut' && $hammerGood['body']['reward'] === 3,
    'Schlag bei Hitze 75% (optimal) ergibt "gut" (+3 Metall)');

$pdo->prepare('UPDATE players SET forge_heat = 50, forge_heat_updated_at = ? WHERE device_id = ?')
    ->execute([microtime(true), $schmid['deviceId']]);
$hammerOk = apiCall('POST', '/api/personal/forge/hammer', [], $schmid['token']);
check($hammerOk['status'] === 200 && $hammerOk['body']['zone'] === 'mittel' && $hammerOk['body']['reward'] === 1,
    'Schlag bei Hitze 50% (Zwischenzone) ergibt "mittel" (+1 Metall)');

$pdo->prepare('UPDATE players SET forge_heat = 97, forge_heat_updated_at = ? WHERE device_id = ?')
    ->execute([microtime(true), $schmid['deviceId']]);
$hammerHot = apiCall('POST', '/api/personal/forge/hammer', [], $schmid['token']);
check($hammerHot['status'] === 200 && $hammerHot['body']['zone'] === 'zu_heiss' && $hammerHot['body']['reward'] === 0,
    'Schlag bei Hitze 97% (überhitzt) ergibt "zu_heiss" (+0 Metall)');

// Blasebalg: Hitze 50 vor 0s -> +10 erwartet (kein Zerfall in der Zwischenzeit).
$pdo->prepare('UPDATE players SET forge_heat = 50, forge_heat_updated_at = ? WHERE device_id = ?')
    ->execute([microtime(true), $schmid['deviceId']]);
$bellowsResult = apiCall('POST', '/api/personal/forge/bellows', [], $schmid['token']);
check($bellowsResult['status'] === 200 && abs($bellowsResult['body']['heat'] - 60.0) < 1.0,
    'Blasebalg erhöht die Hitze um 10% (50 -> ~60)');

// Zerfall: Hitze 100 vor 2s gesetzt -> bei 5%/s Zerfall sollten jetzt ~90% übrig sein (noch "gut").
$pdo->prepare('UPDATE players SET forge_heat = 100, forge_heat_updated_at = ? WHERE device_id = ?')
    ->execute([microtime(true) - 2, $schmid['deviceId']]);
$hammerDecay = apiCall('POST', '/api/personal/forge/hammer', [], $schmid['token']);
check($hammerDecay['status'] === 200 && $hammerDecay['body']['heat'] <= 91 && $hammerDecay['body']['heat'] >= 89,
    'Hitze zerfällt korrekt über die Zeit (100% vor 2s -> ca. 90%)');

// Fortschrittsziel: knapp unter dem Ziel von 30 -> ein weiterer "guter" Treffer beendet die Runde.
$pdo->prepare('UPDATE players SET forge_progress_metall = 28, forge_heat = 75, forge_heat_updated_at = ? WHERE device_id = ?')
    ->execute([microtime(true), $schmid['deviceId']]);
$hammerFinal = apiCall('POST', '/api/personal/forge/hammer', [], $schmid['token']);
check($hammerFinal['status'] === 200 && $hammerFinal['body']['roundOver'] === true && $hammerFinal['body']['progressMetall'] === 31,
    'Fortschrittsziel erreicht (28+3=31>=30) beendet die Runde');

$hammerAfterOver = apiCall('POST', '/api/personal/forge/hammer', [], $schmid['token']);
check($hammerAfterOver['status'] === 409, 'Schlag nach Rundenende ohne neue Runde abgelehnt (409)');

$pdo->prepare('UPDATE players SET last_forge_round_at = UTC_TIMESTAMP() WHERE device_id = ?')->execute([$schmid['deviceId']]);
$forgeStartTooSoon = apiCall('POST', '/api/personal/forge/start', [], $schmid['token']);
check($forgeStartTooSoon['status'] === 429, 'Neue Schmiede-Runde während Abklingzeit abgelehnt (429)');

// Zeitablauf: Rundenstart per DB weit in die Vergangenheit setzen -> abgelaufen, auch ohne
// Fortschrittsziel.
$pdo->prepare('UPDATE players SET last_forge_round_at = NULL WHERE device_id = ?')->execute([$schmid['deviceId']]);
apiCall('POST', '/api/personal/forge/start', [], $schmid['token']);
$pdo->prepare('UPDATE players SET forge_round_started_at = ? WHERE device_id = ?')
    ->execute([microtime(true) - 999, $schmid['deviceId']]);
$hammerExpired = apiCall('POST', '/api/personal/forge/hammer', [], $schmid['token']);
check($hammerExpired['status'] === 409, 'Schlag nach Zeitablauf der Runde abgelehnt (409)');

$schmidState = apiCall('GET', '/api/state', null, $schmid['token']);
check($schmidState['body']['personal']['metall'] === 10, 'Alle gewerteten Treffer wurden gutgeschrieben (0+3+1+0+3+3=10 Metall)');

// --- Test 12: Minispiele/Sammeln bleiben auch MIT Verein nutzbar, Belohnung geht an den Verein ---

echo "Test 12: Minispiele mit Verein - Belohnung geht in den Vereins-Rohstoffpool\n";
$wirtin = registerPlayer($createdDeviceIds, 'wirtin');
giveStarterGear($pdo, $wirtin['deviceId']);
$foundResult = apiCall('POST', '/api/club/found', ['name' => 'Rohstoff-Testverein'], $wirtin['token']);
check($foundResult['status'] === 200, 'Verein für den Minispiel-Zugriffstest gegründet');

$clubBefore = apiCall('GET', '/api/state', null, $wirtin['token'])['body']['club'];

$colormatchStartWithClub = apiCall('POST', '/api/personal/colormatch/start', [], $wirtin['token']);
check($colormatchStartWithClub['status'] === 200, 'Farben-Merkspiel startet trotz Verein (409 wäre der alte Bug)');
// Absichtlich falsch tippen (leere Eingabe statt der ersten Farbe) - einfachster Weg, in einem
// Zug einen definierten Trostpreis (5) auszulösen, ohne die echte Zufallsfolge zu kennen.
$colormatchSubmitWithClub = apiCall('POST', '/api/personal/colormatch/submit', ['taps' => [-1]], $wirtin['token']);
check($colormatchSubmitWithClub['status'] === 200 && $colormatchSubmitWithClub['body']['reward'] === 5,
    'Farben-Merkspiel trotz Verein gewertet (Trostpreis 5 Pigment bei falschem ersten Tipp)');

$chopStartWithClub = apiCall('POST', '/api/personal/forge/start', [], $wirtin['token']);
check($chopStartWithClub['status'] === 200, 'Schmiede-Runde startet trotz Verein (409 wäre der alte Bug)');
$pdo->prepare('UPDATE players SET forge_heat = 75, forge_heat_updated_at = ? WHERE device_id = ?')
    ->execute([microtime(true), $wirtin['deviceId']]);
$hammerWithClub = apiCall('POST', '/api/personal/forge/hammer', [], $wirtin['token']);
check($hammerWithClub['status'] === 200 && $hammerWithClub['body']['reward'] === 3, 'Hammerschlag trotz Verein gewertet (+3 Metall)');

// Sobald ein Spieler einem Verein angehört, liefert state() keinen 'personal'-Zweig mehr (siehe
// GameEngine::state()) - persönliche Spalten direkt per DB gegenprüfen statt über die API.
$wirtinPersonalStmt = $pdo->prepare('SELECT pigment, metall FROM players WHERE device_id = ?');
$wirtinPersonalStmt->execute([$wirtin['deviceId']]);
$wirtinPersonal = $wirtinPersonalStmt->fetch(PDO::FETCH_ASSOC);
check((int) $wirtinPersonal['pigment'] === 0 && (int) $wirtinPersonal['metall'] === 0,
    'Persönliche Rohstoffe des Mitglieds bleiben unverändert (0) - die Belohnung ging NICHT dorthin');

$stateAfter = apiCall('GET', '/api/state', null, $wirtin['token']);
check($stateAfter['body']['club']['pigment'] === $clubBefore['pigment'] + 5,
    'Vereins-Pigment um die Sammel-Menge (5) gestiegen');
check($stateAfter['body']['club']['metall'] === $clubBefore['metall'] + 3,
    'Vereins-Metall um die Hammerschlag-Belohnung (3) gestiegen');

// --- Test 13: Admin-Panel ---

echo "Test 13: Admin-Panel\n";

$loginWrong = apiCall('POST', '/api/admin/login', ['password' => 'ganz-sicher-falsch']);
check($loginWrong['status'] === 401, 'Admin-Login mit falschem Passwort abgelehnt (401)');

$loginOk = apiCall('POST', '/api/admin/login', ['password' => $ADMIN_PASSWORD]);
check($loginOk['status'] === 200 && !empty($loginOk['body']['token']), 'Admin-Login mit korrektem Passwort liefert Token');
$adminToken = $loginOk['body']['token'];

$playersNoAuth = apiCall('GET', '/api/admin/players');
check($playersNoAuth['status'] === 401, 'Admin-Endpunkt ohne Token abgelehnt (401)');

$adminAlex = registerPlayer($createdDeviceIds, 'adminalex');
$playersList = apiCall('GET', '/api/admin/players', null, $adminToken);
check($playersList['status'] === 200 && is_array($playersList['body']['players']), 'Admin: Spielerliste abrufbar');

$stmt = $pdo->prepare('SELECT id FROM players WHERE device_id = ?');
$stmt->execute([$adminAlex['deviceId']]);
$adminAlexId = (int) $stmt->fetchColumn();

$updatePlayer = apiCall('POST', '/api/admin/players/update', ['playerId' => $adminAlexId, 'holz' => 77], $adminToken);
check($updatePlayer['status'] === 200, 'Admin: Spieler-Rohstoff aktualisiert');
$checkPlayerStmt = $pdo->prepare('SELECT holz FROM players WHERE id = ?');
$checkPlayerStmt->execute([$adminAlexId]);
check((int) $checkPlayerStmt->fetchColumn() === 77, 'Admin-Update des Spieler-Holz tatsächlich in der DB angekommen');

$clubsList = apiCall('GET', '/api/admin/clubs', null, $adminToken);
check($clubsList['status'] === 200 && is_array($clubsList['body']['clubs']), 'Admin: Vereinsliste abrufbar');

// WICHTIG: einen EIGENS für diesen Test gegründeten Verein verwenden, NIEMALS irgendeinen
// Verein aus der Gesamtliste (clubsList[0] wäre u.U. ein echter, bereits bestehender Verein des
// Nutzers aus der laufenden Dev-DB, nicht nur Testdaten dieses Laufs - genau dieser Fehler ist
// einmal passiert und hat den Kassenstand eines echten Vereins überschrieben, siehe
// Projekt-Memory).
$adminClubOwner = registerPlayer($createdDeviceIds, 'adminclub');
giveStarterGear($pdo, $adminClubOwner['deviceId']);
apiCall('POST', '/api/club/found', ['name' => 'Admin-Test-Verein'], $adminClubOwner['token']);
$adminClubIdStmt = $pdo->prepare('SELECT id FROM clubs WHERE obmann_player_id = (SELECT id FROM players WHERE device_id = ?)');
$adminClubIdStmt->execute([$adminClubOwner['deviceId']]);
$adminClubId = (int) $adminClubIdStmt->fetchColumn();

$updateClub = apiCall('POST', '/api/admin/clubs/update', ['clubId' => $adminClubId, 'credits' => 4321], $adminToken);
check($updateClub['status'] === 200, 'Admin: Vereins-Kasse aktualisiert');
$checkClubStmt = $pdo->prepare('SELECT credits FROM clubs WHERE id = ?');
$checkClubStmt->execute([$adminClubId]);
check((int) $checkClubStmt->fetchColumn() === 4321, 'Admin-Update der Vereinskasse tatsächlich in der DB angekommen');

$catalogList = apiCall('GET', '/api/admin/equipment-catalog', null, $adminToken);
check($catalogList['status'] === 200 && isset($catalogList['body']['equipmentCatalog'][0]['levelId']),
    'Admin: Ausrüstungskatalog abrufbar (mit levelId)');
$firstLevelId = $catalogList['body']['equipmentCatalog'][0]['levelId'];
$originalCostHolz = $catalogList['body']['equipmentCatalog'][0]['costHolz'];

$updateCatalog = apiCall('POST', '/api/admin/equipment-catalog/update', ['levelId' => $firstLevelId, 'costHolz' => 999], $adminToken);
check($updateCatalog['status'] === 200, 'Admin: Katalog-Preis aktualisiert');
$checkCatalogStmt = $pdo->prepare('SELECT cost_holz FROM equipment_levels WHERE id = ?');
$checkCatalogStmt->execute([$firstLevelId]);
check((int) $checkCatalogStmt->fetchColumn() === 999, 'Admin-Update des Katalog-Preises tatsächlich in der DB angekommen');
// Zurücksetzen, damit der Katalog für spätere Testläufe/die Dev-Session unverändert bleibt.
$pdo->prepare('UPDATE equipment_levels SET cost_holz = ? WHERE id = ?')->execute([$originalCostHolz, $firstLevelId]);

$configList = apiCall('GET', '/api/admin/config', null, $adminToken);
check($configList['status'] === 200 && count($configList['body']['config']) > 20,
    'Admin: Config-Werte abrufbar (alle Minispiel-/Balance-Konstanten gelistet)');

$updateConfigWrongKey = apiCall('POST', '/api/admin/config/update', ['key' => 'GIBT_ES_NICHT', 'value' => 1], $adminToken);
check($updateConfigWrongKey['status'] === 404, 'Admin: unbekannter Config-Key abgelehnt (404)');

// Config-Änderung wirkt sich TATSÄCHLICH auf die Spiellogik aus, nicht nur auf die DB-Zeile -
// FORGE_TARGET_METALL von 30 auf 2 setzen, ein einzelner guter Treffer muss die Runde dann
// sofort beenden.
$updateConfig = apiCall('POST', '/api/admin/config/update', ['key' => 'FORGE_TARGET_METALL', 'value' => 2], $adminToken);
check($updateConfig['status'] === 200, 'Admin: Config-Wert aktualisiert');

$configSchmid = registerPlayer($createdDeviceIds, 'configschmid');
apiCall('POST', '/api/personal/forge/start', [], $configSchmid['token']);
$pdo->prepare('UPDATE players SET forge_heat = 75, forge_heat_updated_at = ? WHERE device_id = ?')
    ->execute([microtime(true), $configSchmid['deviceId']]);
$configHammer = apiCall('POST', '/api/personal/forge/hammer', [], $configSchmid['token']);
check($configHammer['status'] === 200 && $configHammer['body']['targetMetall'] === 2 && $configHammer['body']['roundOver'] === true,
    'Geänderter Config-Wert (FORGE_TARGET_METALL=2) wirkt sich sofort auf die Spiellogik aus');

// Zurücksetzen, damit die Dev-Session/spätere Testläufe mit dem Standardwert weiterlaufen.
apiCall('POST', '/api/admin/config/update', ['key' => 'FORGE_TARGET_METALL', 'value' => 30], $adminToken);

// --- Test 14: Farben-Merkspiel ---

echo "Test 14: Farben-Merkspiel\n";
$farbi = registerPlayer($createdDeviceIds, 'farbi');

$submitWithoutRound = apiCall('POST', '/api/personal/colormatch/submit', ['taps' => [0]], $farbi['token']);
check($submitWithoutRound['status'] === 409, 'Tipp ohne aktive Runde abgelehnt (409)');

$start1 = apiCall('POST', '/api/personal/colormatch/start', [], $farbi['token']);
check($start1['status'] === 200 && count($start1['body']['sequence']) === 5 && $start1['body']['roundsTotal'] === 5,
    'Runde gestartet, Folge mit 5 Farben erhalten');
$sequence = $start1['body']['sequence'];
$colorCount = $start1['body']['colorCount'];

$round1 = apiCall('POST', '/api/personal/colormatch/submit', ['taps' => [$sequence[0]]], $farbi['token']);
check($round1['status'] === 200 && $round1['body']['correct'] === true && $round1['body']['complete'] === false,
    'Runde 1 korrekt getippt, Spiel läuft weiter');

$round2 = apiCall('POST', '/api/personal/colormatch/submit', ['taps' => [$sequence[0], $sequence[1]]], $farbi['token']);
check($round2['status'] === 200 && $round2['body']['correct'] === true && $round2['body']['complete'] === false,
    'Runde 2 korrekt getippt, Spiel läuft weiter');

// Runde 3 absichtlich falsch tippen (dritte Farbe durch eine garantiert andere ersetzen).
$wrongColor = ($sequence[2] + 1) % $colorCount;
$round3Wrong = apiCall('POST', '/api/personal/colormatch/submit', ['taps' => [$sequence[0], $sequence[1], $wrongColor]], $farbi['token']);
check($round3Wrong['status'] === 200 && $round3Wrong['body']['correct'] === false && $round3Wrong['body']['complete'] === true
    && $round3Wrong['body']['roundsReached'] === 2 && $round3Wrong['body']['reward'] === 5,
    'Runde 3 falsch getippt - Scheitern nach 2 geschafften Runden, Belohnung 2*2+1*2*1/2=5 (= Trostpreis-Untergrenze)');

$submitAfterOver = apiCall('POST', '/api/personal/colormatch/submit', ['taps' => [0]], $farbi['token']);
check($submitAfterOver['status'] === 409, 'Tipp nach Rundenende ohne neue Runde abgelehnt (409)');

$pdo->prepare('UPDATE players SET last_colormatch_round_at = UTC_TIMESTAMP() WHERE device_id = ?')->execute([$farbi['deviceId']]);
$startTooSoon = apiCall('POST', '/api/personal/colormatch/start', [], $farbi['token']);
check($startTooSoon['status'] === 429, 'Neue Runde während Abklingzeit abgelehnt (429)');

// Abklingzeit per DB überspringen, dann eine Runde komplett fehlerfrei bis zum vollen Erfolg spielen.
$pdo->prepare('UPDATE players SET last_colormatch_round_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE device_id = ?')->execute([$farbi['deviceId']]);
$start2 = apiCall('POST', '/api/personal/colormatch/start', [], $farbi['token']);
$sequence2 = $start2['body']['sequence'];

$lastResult = null;
for ($round = 1; $round <= 5; $round++) {
    $lastResult = apiCall('POST', '/api/personal/colormatch/submit', ['taps' => array_slice($sequence2, 0, $round)], $farbi['token']);
}
check($lastResult['status'] === 200 && $lastResult['body']['correct'] === true && $lastResult['body']['complete'] === true
    && $lastResult['body']['roundsReached'] === 5 && $lastResult['body']['reward'] === 20,
    'Alle 5 Runden korrekt getippt - voller Erfolg, Belohnung 5*2+1*5*4/2=20 Pigment');

$farbiState = apiCall('GET', '/api/state', null, $farbi['token']);
check($farbiState['body']['personal']['pigment'] === 25, 'Trostpreis (5) + voller Erfolg (20) = 25 Pigment gesamt');

// --- Test 15: Vereinschat ---

echo "Test 15: Vereinschat\n";

// $adminClubOwner/$adminClubId stammen aus Test 13 - dort bereits ein eigens für Tests
// gegründeter Verein, nicht irgendein echter Verein aus der Dev-DB (siehe Kommentar dort).
$chatOutsider = registerPlayer($createdDeviceIds, 'chatoutsider');
$chatNoClub = apiCall('POST', '/api/club/chat/send', ['body' => 'Hallo'], $chatOutsider['token']);
check($chatNoClub['status'] === 403, 'Chat-Nachricht ohne Verein abgelehnt (403)');

$chatTooLong = apiCall('POST', '/api/club/chat/send', ['body' => str_repeat('x', 501)], $adminClubOwner['token']);
check($chatTooLong['status'] === 422, 'Zu lange Chat-Nachricht abgelehnt (422)');

$chatSend1 = apiCall('POST', '/api/club/chat/send', ['body' => 'Servus zusammen'], $adminClubOwner['token']);
check($chatSend1['status'] === 200, 'Erste Chat-Nachricht gesendet');

$chatMember = registerPlayer($createdDeviceIds, 'chatmember');
giveStarterGear($pdo, $chatMember['deviceId']);
apiCall('POST', '/api/club/apply', ['clubId' => $adminClubId, 'requestedRole' => 'treiber'], $chatMember['token']);
$chatApplications = apiCall('GET', '/api/state', null, $adminClubOwner['token'])['body']['applications'];
apiCall('POST', '/api/club/applications/decide', ['applicationId' => $chatApplications[0]['id'], 'accept' => true], $adminClubOwner['token']);

$chatSend2 = apiCall('POST', '/api/club/chat/send', ['body' => 'Willkommen im Verein!'], $chatMember['token']);
check($chatSend2['status'] === 200, 'Zweites Vereinsmitglied kann ebenfalls chatten');

$chatHistory = apiCall('GET', '/api/club/chat/messages?afterId=0', null, $adminClubOwner['token']);
check($chatHistory['status'] === 200 && count($chatHistory['body']['messages']) === 2
    && $chatHistory['body']['messages'][0]['body'] === 'Servus zusammen'
    && $chatHistory['body']['messages'][1]['body'] === 'Willkommen im Verein!',
    'Chat-Verlauf enthält beide Nachrichten in Reihenfolge');
$lastChatId = $chatHistory['body']['messages'][1]['id'];

$chatPollAfter = apiCall('GET', '/api/club/chat/messages?afterId=' . $lastChatId, null, $adminClubOwner['token']);
check($chatPollAfter['status'] === 200 && count($chatPollAfter['body']['messages']) === 0,
    'Polling mit afterId der letzten Nachricht liefert keine (alten) Nachrichten erneut');

$chatOutsiderRead = apiCall('GET', '/api/club/chat/messages?afterId=0', null, $chatOutsider['token']);
check($chatOutsiderRead['status'] === 403, 'Chat-Verlauf für Nicht-Vereinsmitglied abgelehnt (403)');

// --- Test 16: Admin-Ankündigungen ---

echo "Test 16: Admin-Ankündigungen\n";

$annoNoAuth = apiCall('GET', '/api/admin/announcements');
check($annoNoAuth['status'] === 401, 'Ankündigungen ohne Admin-Token abgelehnt (401)');

$annoCreate = apiCall('POST', '/api/admin/announcements/create',
    ['title' => 'Testwartung', 'body' => 'Testlauf-Ankündigung, wird am Ende wieder gelöscht.'], $adminToken);
check($annoCreate['status'] === 200, 'Ankündigung erstellt');

$annoCreateInvalid = apiCall('POST', '/api/admin/announcements/create', ['title' => '', 'body' => 'x'], $adminToken);
check($annoCreateInvalid['status'] === 422, 'Ankündigung ohne Titel abgelehnt (422)');

$annoList = apiCall('GET', '/api/admin/announcements', null, $adminToken);
check($annoList['status'] === 200 && $annoList['body']['announcements'][0]['title'] === 'Testwartung',
    'Admin: Ankündigungsliste enthält die neue Ankündigung (neueste zuerst)');
$annoId = $annoList['body']['announcements'][0]['id'];

$anyPlayerState = apiCall('GET', '/api/state', null, $farbi['token']);
check($anyPlayerState['body']['announcements'][0]['id'] === $annoId,
    'state() liefert die neueste Ankündigung an einen beliebigen Spieler (unabhängig vom Vereinsstatus)');

$annoDelete = apiCall('POST', '/api/admin/announcements/delete', ['id' => $annoId], $adminToken);
check($annoDelete['status'] === 200, 'Ankündigung gelöscht');

$annoDeleteAgain = apiCall('POST', '/api/admin/announcements/delete', ['id' => $annoId], $adminToken);
check($annoDeleteAgain['status'] === 404, 'Erneutes Löschen derselben Ankündigung abgelehnt (404)');

// --- Test 17: Admin-Veranstaltungen ---

echo "Test 17: Admin-Veranstaltungen\n";

$annoListNoAuth = apiCall('GET', '/api/admin/events');
check($annoListNoAuth['status'] === 401, 'Veranstaltungsliste ohne Admin-Token abgelehnt (401)');

$futureSlot = gmdate('Y-m-d\TH:i:s\Z', time() + 2 * 86400);
$futureDeadline = gmdate('Y-m-d\TH:i:s\Z', time() + 86400);

$eventCreateInvalidOrder = apiCall('POST', '/api/admin/events/create', [
    'name' => 'Ungültige Reihenfolge', 'tier' => 1,
    'slotAt' => $futureDeadline, 'applicationDeadline' => $futureSlot,
], $adminToken);
check($eventCreateInvalidOrder['status'] === 422, 'Bewerbungsfrist nach Auftrittstermin abgelehnt (422)');

$eventCreatePastDeadline = apiCall('POST', '/api/admin/events/create', [
    'name' => 'Frist in Vergangenheit', 'tier' => 1,
    'slotAt' => $futureSlot, 'applicationDeadline' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600),
], $adminToken);
check($eventCreatePastDeadline['status'] === 422, 'Bewerbungsfrist in der Vergangenheit abgelehnt (422)');

$eventCreate = apiCall('POST', '/api/admin/events/create', [
    'name' => 'Admin-Test-Veranstaltung', 'tier' => 2,
    'slotAt' => $futureSlot, 'applicationDeadline' => $futureDeadline,
    'minMembers' => 3, 'minEquipmentQuality' => 2, 'maxWinners' => 1,
    'rewardCredits' => 50, 'rewardReputation' => 5, 'rewardHolz' => 10,
], $adminToken);
check($eventCreate['status'] === 200, 'Veranstaltung mit Rahmenbedingungen erstellt');

$adminEventsList = apiCall('GET', '/api/admin/events', null, $adminToken);
$createdEvent = null;
foreach ($adminEventsList['body']['events'] as $e) {
    if ($e['name'] === 'Admin-Test-Veranstaltung') {
        $createdEvent = $e;
    }
}
check($createdEvent !== null && $createdEvent['minMembers'] === 3 && $createdEvent['minEquipmentQuality'] === 2
    && $createdEvent['resolved'] === false && $createdEvent['applicationCount'] === 0,
    'Admin: neue Veranstaltung erscheint in der Liste mit den eingegebenen Rahmenbedingungen');
$createdEventId = $createdEvent['id'];

$publicEventList = apiCall('GET', '/api/state', null, $farbi['token']);
$publicEvent = null;
foreach ($publicEventList['body']['openEvents'] as $e) {
    if ($e['id'] === $createdEventId) {
        $publicEvent = $e;
    }
}
check($publicEvent !== null && $publicEvent['minMembers'] === 3, 'Veranstaltung erscheint auch im Spiel als offene Veranstaltung');

$eventDelete = apiCall('POST', '/api/admin/events/delete', ['id' => $createdEventId], $adminToken);
check($eventDelete['status'] === 200, 'Admin: Veranstaltung gelöscht');

$eventDeleteAgain = apiCall('POST', '/api/admin/events/delete', ['id' => $createdEventId], $adminToken);
check($eventDeleteAgain['status'] === 404, 'Erneutes Löschen derselben Veranstaltung abgelehnt (404)');

// --- Test 18: Maske-Baukasten (rein kosmetisch) ---

echo "Test 18: Maske-Baukasten\n";

$maskPlayer = registerPlayer($createdDeviceIds, 'maskbaukasten');

$initialState = apiCall('GET', '/api/state', null, $maskPlayer['token']);
check($initialState['body']['player']['maskHornVariant'] === null
    && $initialState['body']['player']['maskFacepaintVariant'] === null
    && $initialState['body']['player']['maskQuality'] === 0,
    'Frischer Spieler: keine Maske-Variante gesetzt, Maske-Qualität 0 (Legacy-Look)');
$hornSlotPresent = false;
$facepaintSlotPresent = false;
foreach ($initialState['body']['maskVariants'] as $v) {
    if ($v['slot'] === 'horn') $hornSlotPresent = true;
    if ($v['slot'] === 'facepaint') $facepaintSlotPresent = true;
}
check($hornSlotPresent && $facepaintSlotPresent, 'state() liefert Katalog mit beiden Slots (horn/facepaint)');

$setWithoutMaske = apiCall('POST', '/api/mask/variant', ['slot' => 'horn', 'variantKey' => 'kurz_gerade'], $maskPlayer['token']);
check($setWithoutMaske['status'] === 403, 'Variante ohne eigene Maske abgelehnt (403)');

$pdo->prepare('UPDATE players SET holz = 100, fell = 100, metall = 100, pigment = 100 WHERE device_id = ?')
    ->execute([$maskPlayer['deviceId']]);
apiCall('POST', '/api/personal/craft', ['equipmentTypeId' => 1], $maskPlayer['token']);

$setUnknownSlot = apiCall('POST', '/api/mask/variant', ['slot' => 'ohr', 'variantKey' => 'x'], $maskPlayer['token']);
check($setUnknownSlot['status'] === 422, 'Unbekannter Slot abgelehnt (422)');

$setUnknownVariant = apiCall('POST', '/api/mask/variant', ['slot' => 'horn', 'variantKey' => 'gibt_es_nicht'], $maskPlayer['token']);
check($setUnknownVariant['status'] === 404, 'Unbekannte Variante abgelehnt (404)');

$setQ2WithOnlyQ1 = apiCall('POST', '/api/mask/variant', ['slot' => 'facepaint', 'variantKey' => 'zickzack'], $maskPlayer['token']);
check($setQ2WithOnlyQ1['status'] === 403, 'Q2-Variante bei nur Q1-Maske abgelehnt (403)');

$setHorn = apiCall('POST', '/api/mask/variant', ['slot' => 'horn', 'variantKey' => 'kurz_gerade'], $maskPlayer['token']);
check($setHorn['status'] === 200, 'Q1-Horn-Variante gesetzt');

$stateAfterSet = apiCall('GET', '/api/state', null, $maskPlayer['token']);
check($stateAfterSet['body']['player']['maskHornVariant'] === 'kurz_gerade'
    && $stateAfterSet['body']['player']['maskFacepaintVariant'] === null
    && $stateAfterSet['body']['player']['maskQuality'] === 1,
    'state() zeigt gesetzte Horn-Variante, Bemalung weiterhin Legacy, Maske-Qualität 1');

giveStarterGear($pdo, $maskPlayer['deviceId']);
apiCall('POST', '/api/club/found', ['name' => 'Baukasten-Test-Verein ' . bin2hex(random_bytes(2))], $maskPlayer['token']);
$stateAfterClub = apiCall('GET', '/api/state', null, $maskPlayer['token']);
check($stateAfterClub['body']['player']['maskHornVariant'] === 'kurz_gerade',
    'Horn-Variante bleibt nach Vereinsgründung erhalten (player-Block statt personal-Block)');

$resetHorn = apiCall('POST', '/api/mask/variant', ['slot' => 'horn', 'variantKey' => null], $maskPlayer['token']);
check($resetHorn['status'] === 200, 'Variante auf Legacy zurückgesetzt');
$stateAfterReset = apiCall('GET', '/api/state', null, $maskPlayer['token']);
check($stateAfterReset['body']['player']['maskHornVariant'] === null, 'state() zeigt wieder Legacy-Look nach Reset');

// --- Test 19: Maske-Baukasten - freie Platzierung (Position/Drehung/Größe) ---

echo "Test 19: Maske-Baukasten - freie Platzierung\n";

$transformPlayer = registerPlayer($createdDeviceIds, 'masktransform');
$pdo->prepare('UPDATE players SET holz = 100, fell = 100, metall = 100, pigment = 100 WHERE device_id = ?')
    ->execute([$transformPlayer['deviceId']]);
apiCall('POST', '/api/personal/craft', ['equipmentTypeId' => 1], $transformPlayer['token']);

$initialTransforms = apiCall('GET', '/api/state', null, $transformPlayer['token']);
check($initialTransforms['body']['maskTransforms'] === [], 'Frischer Spieler hat noch keine gespeicherten Platzierungen');

$transformWithoutVariant = apiCall('POST', '/api/mask/transform',
    ['slot' => 'horn', 'variantKey' => 'gibt_es_nicht', 'offsetX' => 5, 'offsetY' => 5, 'rotation' => 10, 'scale' => 1.2],
    $transformPlayer['token']);
check($transformWithoutVariant['status'] === 404, 'Platzierung für unbekannte Variante abgelehnt (404)');

$transformQ2 = apiCall('POST', '/api/mask/transform',
    ['slot' => 'horn', 'variantKey' => 'lang_gedreht', 'offsetX' => 0, 'offsetY' => 0, 'rotation' => 0, 'scale' => 1],
    $transformPlayer['token']);
check($transformQ2['status'] === 403, 'Platzierung für Variante ohne ausreichende Qualität abgelehnt (403)');

$setTransform = apiCall('POST', '/api/mask/transform',
    ['slot' => 'horn', 'variantKey' => 'kurz_gerade', 'offsetX' => 20, 'offsetY' => -15, 'rotation' => 25, 'scale' => 1.3],
    $transformPlayer['token']);
check($setTransform['status'] === 200, 'Platzierung gespeichert');

$stateAfterTransform = apiCall('GET', '/api/state', null, $transformPlayer['token']);
$savedTransform = $stateAfterTransform['body']['maskTransforms'][0] ?? null;
check($savedTransform !== null && $savedTransform['slot'] === 'horn' && $savedTransform['variantKey'] === 'kurz_gerade'
    && abs($savedTransform['offsetX'] - 20) < 0.01 && abs($savedTransform['offsetY'] - (-15)) < 0.01
    && abs($savedTransform['rotation'] - 25) < 0.01 && abs($savedTransform['scale'] - 1.3) < 0.01,
    'state() liefert die gespeicherte Platzierung exakt zurück');

$clampedTransform = apiCall('POST', '/api/mask/transform',
    ['slot' => 'horn', 'variantKey' => 'kurz_gerade', 'offsetX' => 9999, 'offsetY' => -9999, 'rotation' => 999, 'scale' => 99],
    $transformPlayer['token']);
check($clampedTransform['status'] === 200, 'Extremwerte werden nicht abgelehnt, sondern gekappt');
$stateAfterClamp = apiCall('GET', '/api/state', null, $transformPlayer['token']);
$clamped = $stateAfterClamp['body']['maskTransforms'][0];
check((float) $clamped['offsetX'] === 150.0 && (float) $clamped['offsetY'] === -150.0
    && (float) $clamped['rotation'] === 180.0 && (float) $clamped['scale'] === 2.0,
    'Platzierungswerte wurden serverseitig auf die erlaubten Grenzen gekappt');

$overwriteTransform = apiCall('POST', '/api/mask/transform',
    ['slot' => 'horn', 'variantKey' => 'kurz_gerade', 'offsetX' => 0, 'offsetY' => 0, 'rotation' => 0, 'scale' => 1],
    $transformPlayer['token']);
check($overwriteTransform['status'] === 200, 'Erneutes Speichern derselben slot+variant-Kombination überschreibt (kein Duplikat)');
$stateAfterOverwrite = apiCall('GET', '/api/state', null, $transformPlayer['token']);
check(count($stateAfterOverwrite['body']['maskTransforms']) === 1,
    'Weiterhin genau eine gespeicherte Zeile für horn/kurz_gerade (Upsert statt Duplikat)');

// --- Test 19b: Bemalungs-Farbe ---

echo "Test 19b: Bemalungs-Farbe\n";

$colorOnHorn = apiCall('POST', '/api/mask/transform',
    ['slot' => 'horn', 'variantKey' => 'kurz_gerade', 'offsetX' => 0, 'offsetY' => 0, 'rotation' => 0, 'scale' => 1, 'color' => '#ff0000'],
    $transformPlayer['token']);
check($colorOnHorn['status'] === 200, 'Farbe für Hörner wird angenommen (aber ignoriert)');
$stateAfterHornColor = apiCall('GET', '/api/state', null, $transformPlayer['token']);
check($stateAfterHornColor['body']['maskTransforms'][0]['color'] === null,
    'Farbe wird für den Hörner-Slot NICHT gespeichert (nur Bemalung unterstützt Farbe)');

$invalidColor = apiCall('POST', '/api/mask/transform',
    ['slot' => 'facepaint', 'variantKey' => 'punkte', 'offsetX' => 0, 'offsetY' => 0, 'rotation' => 0, 'scale' => 1, 'color' => 'rot'],
    $transformPlayer['token']);
check($invalidColor['status'] === 422, 'Ungültiges Farbformat abgelehnt (422)');

$validColor = apiCall('POST', '/api/mask/transform',
    ['slot' => 'facepaint', 'variantKey' => 'punkte', 'offsetX' => 0, 'offsetY' => 0, 'rotation' => 0, 'scale' => 1, 'color' => '#2e4a6b'],
    $transformPlayer['token']);
check($validColor['status'] === 200, 'Gültige Bemalungs-Farbe gespeichert');
$stateAfterColor = apiCall('GET', '/api/state', null, $transformPlayer['token']);
$facepaintTransform = null;
foreach ($stateAfterColor['body']['maskTransforms'] as $t) {
    if ($t['slot'] === 'facepaint') $facepaintTransform = $t;
}
check($facepaintTransform !== null && $facepaintTransform['color'] === '#2e4a6b',
    'state() liefert die gespeicherte Bemalungs-Farbe zurück');

// --- Test 20: Saison mit Finale + Vereins-Rangliste ---

echo "Test 20: Saison mit Finale + Vereins-Rangliste\n";

$seasonProbe = registerPlayer($createdDeviceIds, 'seasonprobe');
$stateNoSeason = apiCall('GET', '/api/state', null, $seasonProbe['token']);
check($stateNoSeason['body']['season'] === null, 'Ohne laufende Saison liefert state() season=null');

$suffix = bin2hex(random_bytes(3));
$seasonName = 'Testsaison ' . $suffix;
$seasonCreate = apiCall('POST', '/api/admin/seasons/create', [
    'name' => $seasonName,
    'startsAt' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600),
    'bonusCreditsRank1' => 200, 'bonusCreditsRank2' => 100, 'bonusCreditsRank3' => 0,
    'bonusReputationRank1' => 20, 'bonusReputationRank2' => 10, 'bonusReputationRank3' => 0,
], $adminToken);
check($seasonCreate['status'] === 200, 'Saison angelegt');

$seasonsList = apiCall('GET', '/api/admin/seasons', null, $adminToken);
$season = null;
foreach ($seasonsList['body']['seasons'] as $s) {
    if ($s['name'] === $seasonName) $season = $s;
}
check($season !== null && $season['resolved'] === false, 'Saison erscheint in der Admin-Liste, noch nicht aufgelöst');
$seasonId = $season['id'];

// Zwei dedizierte Test-Vereine - NICHT bestehende Vereine der Dev-DB verwenden (siehe Lektion aus
// Test 13/4321-Credits-Vorfall, Projekt-Memory).
$clubA = registerPlayer($createdDeviceIds, 'seasonclubA');
giveStarterGear($pdo, $clubA['deviceId']);
apiCall('POST', '/api/club/found', ['name' => 'Saison-Verein-A ' . $suffix], $clubA['token']);
$clubAIdStmt = $pdo->prepare('SELECT id FROM clubs WHERE obmann_player_id = (SELECT id FROM players WHERE device_id = ?)');
$clubAIdStmt->execute([$clubA['deviceId']]);
$clubAId = (int) $clubAIdStmt->fetchColumn();

$clubB = registerPlayer($createdDeviceIds, 'seasonclubB');
giveStarterGear($pdo, $clubB['deviceId']);
apiCall('POST', '/api/club/found', ['name' => 'Saison-Verein-B ' . $suffix], $clubB['token']);
$clubBIdStmt = $pdo->prepare('SELECT id FROM clubs WHERE obmann_player_id = (SELECT id FROM players WHERE device_id = ?)');
$clubBIdStmt->execute([$clubB['deviceId']]);
$clubBId = (int) $clubBIdStmt->fetchColumn();

$seasonSlot = gmdate('Y-m-d\TH:i:s\Z', time() + 2 * 86400);
$seasonDeadline = gmdate('Y-m-d\TH:i:s\Z', time() + 86400);

$eventACreate = apiCall('POST', '/api/admin/events/create', [
    'name' => 'Saison-Event-A ' . $suffix, 'tier' => 1,
    'slotAt' => $seasonSlot, 'applicationDeadline' => $seasonDeadline,
    'rewardReputation' => 15, 'seasonId' => $seasonId,
], $adminToken);
check($eventACreate['status'] === 200, 'Saison-Event A erstellt');

$eventBCreate = apiCall('POST', '/api/admin/events/create', [
    'name' => 'Saison-Event-B ' . $suffix, 'tier' => 1,
    'slotAt' => $seasonSlot, 'applicationDeadline' => $seasonDeadline,
    'rewardReputation' => 5, 'seasonId' => $seasonId,
], $adminToken);
check($eventBCreate['status'] === 200, 'Saison-Event B erstellt');

$finaleWithoutSeason = apiCall('POST', '/api/admin/events/create', [
    'name' => 'Finale ohne Saison ' . $suffix, 'tier' => 1,
    'slotAt' => $seasonSlot, 'applicationDeadline' => $seasonDeadline,
    'isFinale' => true,
], $adminToken);
check($finaleWithoutSeason['status'] === 422, 'Finale-Event ohne Saison abgelehnt (422)');

$finaleCreate = apiCall('POST', '/api/admin/events/create', [
    'name' => 'Saison-Finale ' . $suffix, 'tier' => 3,
    'slotAt' => $seasonSlot, 'applicationDeadline' => $seasonDeadline,
    'seasonId' => $seasonId, 'isFinale' => true,
], $adminToken);
check($finaleCreate['status'] === 200, 'Finale-Event für die Saison erstellt');

$secondFinale = apiCall('POST', '/api/admin/events/create', [
    'name' => 'Zweites Finale ' . $suffix, 'tier' => 3,
    'slotAt' => $seasonSlot, 'applicationDeadline' => $seasonDeadline,
    'seasonId' => $seasonId, 'isFinale' => true,
], $adminToken);
check($secondFinale['status'] === 422, 'Zweites Finale-Event für dieselbe Saison abgelehnt (422)');

$adminEventsList2 = apiCall('GET', '/api/admin/events', null, $adminToken);
$eventAId = $eventBId = $finaleId = null;
foreach ($adminEventsList2['body']['events'] as $e) {
    if ($e['name'] === 'Saison-Event-A ' . $suffix) $eventAId = $e['id'];
    if ($e['name'] === 'Saison-Event-B ' . $suffix) $eventBId = $e['id'];
    if ($e['name'] === 'Saison-Finale ' . $suffix) $finaleId = $e['id'];
}
check($eventAId !== null && $eventBId !== null && $finaleId !== null, 'Alle drei Saison-Events in der Admin-Liste gefunden');

$applyA = apiCall('POST', '/api/events/apply', ['eventId' => $eventAId], $clubA['token']);
check($applyA['status'] === 200, 'Verein A bewirbt sich für Event A');
$applyB = apiCall('POST', '/api/events/apply', ['eventId' => $eventBId], $clubB['token']);
check($applyB['status'] === 200, 'Verein B bewirbt sich für Event B');

// Nur A/B-Fristen vorspulen, Finale bleibt zunächst offen - damit die Rangliste während der
// laufenden Saison geprüft werden kann, bevor das Finale sie einfriert.
$pdo->prepare('UPDATE events SET application_deadline = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id IN (?, ?)')
    ->execute([$eventAId, $eventBId]);
apiCall('GET', '/api/state', null, $clubA['token']);

$stateClubA = apiCall('GET', '/api/state', null, $clubA['token']);
$leaderboard = $stateClubA['body']['season']['leaderboard'] ?? [];
check($stateClubA['body']['season']['id'] === $seasonId
    && count($leaderboard) === 2
    && $leaderboard[0]['clubId'] === $clubAId && $leaderboard[0]['reputation'] === 15
    && $leaderboard[1]['clubId'] === $clubBId && $leaderboard[1]['reputation'] === 5,
    'Laufende Rangliste zeigt Verein A vor Verein B, sortiert nach in der Saison gewonnener Reputation');
check($stateClubA['body']['season']['ownRank'] === 1, 'Eigener Rang (Verein A) korrekt als Platz 1 ausgewiesen');

// Jetzt das Finale auflösen -> löst zusätzlich die Saison selbst auf.
$pdo->prepare('UPDATE events SET application_deadline = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id = ?')->execute([$finaleId]);
apiCall('GET', '/api/state', null, $clubA['token']);

$seasonResolvedStmt = $pdo->prepare('SELECT resolved FROM seasons WHERE id = ?');
$seasonResolvedStmt->execute([$seasonId]);
check((int) $seasonResolvedStmt->fetchColumn() === 1, 'Saison nach Finale-Auflösung als abgeschlossen markiert');

$seasonResultsStmt = $pdo->prepare(
    'SELECT club_id, rank_position, reputation_earned, bonus_credits_awarded, bonus_reputation_awarded
     FROM season_results WHERE season_id = ? ORDER BY rank_position ASC'
);
$seasonResultsStmt->execute([$seasonId]);
$seasonResults = $seasonResultsStmt->fetchAll(PDO::FETCH_ASSOC);
check(count($seasonResults) === 2
    && (int) $seasonResults[0]['club_id'] === $clubAId && (int) $seasonResults[0]['rank_position'] === 1
    && (int) $seasonResults[0]['reputation_earned'] === 15
    && (int) $seasonResults[0]['bonus_credits_awarded'] === 200 && (int) $seasonResults[0]['bonus_reputation_awarded'] === 20
    && (int) $seasonResults[1]['club_id'] === $clubBId && (int) $seasonResults[1]['rank_position'] === 2
    && (int) $seasonResults[1]['reputation_earned'] === 5
    && (int) $seasonResults[1]['bonus_credits_awarded'] === 100 && (int) $seasonResults[1]['bonus_reputation_awarded'] === 10,
    'Endrangliste korrekt eingefroren, Boni nach Platz gestaffelt (200/20 für Platz 1, 100/10 für Platz 2)');

$clubsFinalStmt = $pdo->prepare('SELECT credits, reputation FROM clubs WHERE id = ?');
$clubsFinalStmt->execute([$clubAId]);
$clubAFinal = $clubsFinalStmt->fetch(PDO::FETCH_ASSOC);
check((int) $clubAFinal['reputation'] === 35 && (int) $clubAFinal['credits'] === 200,
    'Verein A: 15 Ansehen aus Event-Sieg + 20 Saison-Bonus = 35, plus 200 Bonus-Credits gutgeschrieben');

$clubsFinalStmt->execute([$clubBId]);
$clubBFinal = $clubsFinalStmt->fetch(PDO::FETCH_ASSOC);
check((int) $clubBFinal['reputation'] === 15 && (int) $clubBFinal['credits'] === 100,
    'Verein B: 5 Ansehen aus Event-Sieg + 10 Saison-Bonus = 15, plus 100 Bonus-Credits gutgeschrieben');

$stateAfterSeasonEnd = apiCall('GET', '/api/state', null, $clubA['token']);
check($stateAfterSeasonEnd['body']['season'] === null, 'Nach Saisonende liefert state() wieder season=null');

// --- Test 21: Tägliche Quests mit Streak ---

echo "Test 21: Tägliche Quests mit Streak\n";

// Erfüllt genau EINE Einheit Fortschritt der übergebenen Quest (per echtem Endpunkt, keine
// Direkt-Manipulation der progress-Spalte) und liefert die vom Server zurückgemeldete eigene
// Minispiel-Belohnung zurück (NICHT die Quest-Belohnung selbst) - damit lässt sich der
// Ressourcen-Zuwachs später exakt zerlegen, ohne auf eine erzwungene Zufalls-Zone angewiesen zu
// sein (anders als Test 9, hier reicht die vom Server gemeldete reward, egal welche Zone traf).
function advanceQuestUnit(PDO $pdo, array $player, string $key, int $iteration): int
{
    // Cooldown-Spalte der jeweiligen Runde IMMER zurückdatieren, nicht nur ab der zweiten
    // Wiederholung - der Testspieler kann dieselbe Minispiel-Art schon an einem vorherigen
    // simulierten Tag benutzt haben, dessen Cooldown real noch nicht abgelaufen ist (gleicher
    // Kalendertag in echter Zeit, nur quest_date wurde künstlich zurückdatiert).
    $cooldownColumn = [
        'chop' => 'last_chop_round_at', 'fell' => 'last_fell_round_at',
        'forge' => 'last_forge_round_at', 'colormatch' => 'last_colormatch_round_at',
    ][$key];
    if ($iteration === 0) {
        $pdo->prepare("UPDATE players SET {$cooldownColumn} = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE device_id = ?")
            ->execute([$player['deviceId']]);
    }

    switch ($key) {
        case 'chop':
            if ($iteration === 0) {
                apiCall('POST', '/api/personal/chop/start', [], $player['token']);
            }
            $res = apiCall('POST', '/api/personal/chop/swing', [], $player['token']);
            return (int) $res['body']['reward'];

        case 'fell':
            if ($iteration > 0) {
                $pdo->prepare('UPDATE players SET last_fell_round_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE device_id = ?')
                    ->execute([$player['deviceId']]);
            }
            apiCall('POST', '/api/personal/fell/start', [], $player['token']);
            $res = apiCall('POST', '/api/personal/fell/finish', ['spotsCleared' => 7], $player['token']);
            return (int) $res['body']['reward'];

        case 'forge':
            if ($iteration === 0) {
                apiCall('POST', '/api/personal/forge/start', [], $player['token']);
            }
            $res = apiCall('POST', '/api/personal/forge/hammer', [], $player['token']);
            return (int) $res['body']['reward'];

        case 'colormatch':
            if ($iteration > 0) {
                $pdo->prepare('UPDATE players SET last_colormatch_round_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE device_id = ?')
                    ->execute([$player['deviceId']]);
            }
            apiCall('POST', '/api/personal/colormatch/start', [], $player['token']);
            // taps=[] weicht IMMER von der erwarteten (nichtleeren) Folge ab -> Runde endet sofort
            // als "Scheitern" mit mind. Trostpreis - unabhängig von der zufälligen Serverfolge.
            $res = apiCall('POST', '/api/personal/colormatch/submit', ['taps' => []], $player['token']);
            return (int) ($res['body']['reward'] ?? 0);

        default:
            throw new RuntimeException("Unerwarteter Quest-Key: {$key}");
    }
}

const QUEST_KEY_MATERIAL = ['chop' => 'holz', 'fell' => 'fell', 'forge' => 'metall', 'colormatch' => 'pigment'];

/** Erfüllt ALLE heute zugewiesenen Quests vollständig, liefert die Summe der eigenen Minispiel-Belohnungen je Material. */
function completeTodaysQuests(PDO $pdo, array $player, array $items): array
{
    $ownRewardByMaterial = ['holz' => 0, 'fell' => 0, 'metall' => 0, 'pigment' => 0];
    foreach ($items as $item) {
        $material = QUEST_KEY_MATERIAL[$item['key']];
        for ($i = 0; $i < $item['target']; $i++) {
            $ownRewardByMaterial[$material] += advanceQuestUnit($pdo, $player, $item['key'], $i);
        }
    }

    return $ownRewardByMaterial;
}

function resourcesOf(PDO $pdo, string $deviceId): array
{
    $stmt = $pdo->prepare('SELECT holz, fell, metall, pigment FROM players WHERE device_id = ?');
    $stmt->execute([$deviceId]);

    return array_map('intval', $stmt->fetch(PDO::FETCH_ASSOC));
}

$quester = registerPlayer($createdDeviceIds, 'quester');

$stateDay0 = apiCall('GET', '/api/state', null, $quester['token']);
$itemsDay1 = $stateDay0['body']['quests']['items'];
check(count($itemsDay1) === 3, 'Es werden genau 3 Tagesquests zugewiesen');
check($stateDay0['body']['quests']['streak'] === 0, 'Streak startet bei 0');
check(!in_array('chat', array_column($itemsDay1, 'key'), true), 'Ohne Verein wird die Chat-Quest nicht zugewiesen');

$before1 = resourcesOf($pdo, $quester['deviceId']);
$ownReward1 = completeTodaysQuests($pdo, $quester, $itemsDay1);
$after1 = resourcesOf($pdo, $quester['deviceId']);

$stateDay1Done = apiCall('GET', '/api/state', null, $quester['token']);
check($stateDay1Done['body']['quests']['allCompletedToday'] === true, 'Nach Erfüllen aller 3 Quests: allCompletedToday = true');
check($stateDay1Done['body']['quests']['streak'] === 1, 'Streak nach dem ersten vollständigen Tag = 1');

$expectedBonusPerResourceDay1 = 10; // DAILY_QUEST_STREAK_BASE, Tag 1
foreach (['holz', 'fell', 'metall', 'pigment'] as $material) {
    $expectedDelta = $ownReward1[$material] + 3 * 5 /* Einzel-Quest-Belohnung je Quest */ + $expectedBonusPerResourceDay1;
    check($after1[$material] - $before1[$material] === $expectedDelta,
        "Tag 1: {$material}-Zuwachs = eigene Minispiel-Belohnung ({$ownReward1[$material]}) + 3x5 Quest-Bonus + 10 Streak-Bonus = {$expectedDelta}");
}

// Tageswechsel simulieren: heutige Quest-Zeilen + letztes Streak-Datum auf "gestern" zurückdatieren.
$pdo->prepare(
    "UPDATE player_daily_quests pdq JOIN players p ON p.id = pdq.player_id
     SET pdq.quest_date = UTC_DATE() - INTERVAL 1 DAY WHERE p.device_id = ? AND pdq.quest_date = UTC_DATE()"
)->execute([$quester['deviceId']]);
$pdo->prepare('UPDATE players SET quest_streak_last_date = UTC_DATE() - INTERVAL 1 DAY WHERE device_id = ?')
    ->execute([$quester['deviceId']]);

$stateDay2 = apiCall('GET', '/api/state', null, $quester['token']);
$itemsDay2 = $stateDay2['body']['quests']['items'];
check(count($itemsDay2) === 3 && !in_array(true, array_column($itemsDay2, 'completed'), true),
    'Nach simuliertem Tageswechsel: 3 neue, unerfüllte Quests für heute');

$before2 = resourcesOf($pdo, $quester['deviceId']);
$ownReward2 = completeTodaysQuests($pdo, $quester, $itemsDay2);
$after2 = resourcesOf($pdo, $quester['deviceId']);

$stateDay2Done = apiCall('GET', '/api/state', null, $quester['token']);
check($stateDay2Done['body']['quests']['streak'] === 2, 'Streak nach zwei aufeinanderfolgenden vollständigen Tagen = 2');

$expectedBonusPerResourceDay2 = 15; // BASE(10) + STEP(5) * (Tag2 - 1)
foreach (['holz', 'fell', 'metall', 'pigment'] as $material) {
    $expectedDelta = $ownReward2[$material] + 3 * 5 + $expectedBonusPerResourceDay2;
    check($after2[$material] - $before2[$material] === $expectedDelta,
        "Tag 2: {$material}-Zuwachs enthält eskalierten Streak-Bonus (15 statt 10)");
}

// Lückentest: 2 Tage Sprung OHNE dazwischenliegenden Abschluss -> Streak muss auf 1 zurückfallen.
$pdo->prepare(
    "UPDATE player_daily_quests pdq JOIN players p ON p.id = pdq.player_id
     SET pdq.quest_date = UTC_DATE() - INTERVAL 2 DAY WHERE p.device_id = ? AND pdq.quest_date = UTC_DATE()"
)->execute([$quester['deviceId']]);
$pdo->prepare('UPDATE players SET quest_streak_last_date = UTC_DATE() - INTERVAL 2 DAY WHERE device_id = ?')
    ->execute([$quester['deviceId']]);

$stateDay3 = apiCall('GET', '/api/state', null, $quester['token']);
completeTodaysQuests($pdo, $quester, $stateDay3['body']['quests']['items']);
$stateDay3Done = apiCall('GET', '/api/state', null, $quester['token']);
check($stateDay3Done['body']['quests']['streak'] === 1, 'Streak nach 2-Tage-Lücke ohne Abschluss fällt auf 1 zurück statt weiterzuzählen');

// --- Test 22: Vereins-Lexikon / Vereinsrang ---

echo "Test 22: Vereins-Lexikon / Vereinsrang\n";

function setClubReputation(PDO $pdo, int $clubId, int $reputation): void
{
    $pdo->prepare('UPDATE clubs SET reputation = ? WHERE id = ?')->execute([$reputation, $clubId]);
}

$expectedLexikonTiers = [
    [0, 'Neuer Verein'], [50, 'Anerkannter Verein'], [150, 'Respektierter Verein'],
    [400, 'Bekannter Verein'], [800, 'Berühmter Verein'], [1500, 'Legendärer Verein'],
];

function checkLexikonState(array $lexikon, int $reputation, array $expectedTiers, string $label): void
{
    check(count($lexikon) === count($expectedTiers), "{$label}: genau " . count($expectedTiers) . ' Lexikon-Einträge');
    foreach ($lexikon as $i => $entry) {
        [$minRep, $rankName] = $expectedTiers[$i];
        check($entry['minReputation'] === $minRep && $entry['rankName'] === $rankName,
            "{$label}: Eintrag {$i} hat minReputation={$minRep}, rankName={$rankName}");
        $shouldBeUnlocked = $reputation >= $minRep;
        check($entry['unlocked'] === $shouldBeUnlocked, "{$label}: Eintrag {$i} unlocked={$shouldBeUnlocked}");
        if ($shouldBeUnlocked) {
            check($entry['body'] !== null, "{$label}: Eintrag {$i} zeigt Textkörper, wenn freigeschaltet");
        } else {
            check($entry['body'] === null, "{$label}: Eintrag {$i} verbirgt Textkörper, wenn gesperrt");
        }
    }
}

$lexikoner = registerPlayer($createdDeviceIds, 'lexikoner');
giveStarterGear($pdo, $lexikoner['deviceId']);
$lexikonFound = apiCall('POST', '/api/club/found', ['name' => 'Lexikon-Testverein ' . bin2hex(random_bytes(2))], $lexikoner['token']);
$lexikonClubId = (int) $lexikonFound['body']['clubId'];

// Grenzwerte je Schwelle: knapp drunter / genau drauf, um die >=-Semantik zu pinnen.
foreach ([0, 49, 50, 149, 150, 399, 400, 799, 800, 1499, 1500, 9999] as $rep) {
    setClubReputation($pdo, $lexikonClubId, $rep);
    $state = apiCall('GET', '/api/state', null, $lexikoner['token']);
    checkLexikonState($state['body']['lexikon'], $rep, $expectedLexikonTiers, "Ansehen={$rep}");

    $expectedRankName = $expectedLexikonTiers[0][1];
    foreach ($expectedLexikonTiers as [$minRep, $rankName]) {
        if ($rep >= $minRep) $expectedRankName = $rankName;
    }
    check($state['body']['club']['rankName'] === $expectedRankName, "Ansehen={$rep}: club.rankName = {$expectedRankName}");
}

// Spieler ohne Verein: wie Ansehen=0 behandelt, nur die erste Stufe freigeschaltet.
$noClubPlayer = registerPlayer($createdDeviceIds, 'nolexikon');
$noClubState = apiCall('GET', '/api/state', null, $noClubPlayer['token']);
checkLexikonState($noClubState['body']['lexikon'], 0, $expectedLexikonTiers, 'Ohne Verein');

// --- Test 23: Auto-Generierung von Veranstaltungen und Solo-Läufen ---

echo "Test 23: ensureOpenEvents()/ensureOpenSoloLaeufe() - füllt bis Zielwert auf, verdoppelt nicht\n";

function openAutoGeneratedCount(PDO $pdo, string $table): int
{
    $stmt = $pdo->query("SELECT COUNT(*) FROM {$table} WHERE resolved = 0 AND application_deadline > UTC_TIMESTAMP() AND auto_generated = 1");

    return (int) $stmt->fetchColumn();
}

function configValue(PDO $pdo, string $key): string
{
    $stmt = $pdo->prepare('SELECT value FROM game_config WHERE config_key = ?');
    $stmt->execute([$key]);

    return (string) $stmt->fetchColumn();
}

$eventTargetBefore = configValue($pdo, 'EVENT_TARGET_OPEN_COUNT');
$soloTargetBefore = configValue($pdo, 'SOLO_LAUF_TARGET_OPEN_COUNT');
// Baseline-IDs, damit beim Aufräumen NUR die in diesem Testlauf automatisch erzeugten Zeilen
// gelöscht werden, nicht bereits vorher auf dem geteilten Dev-Server vorhandene.
$autoGenEventIdBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM events')->fetchColumn();
$autoGenSoloIdBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM solo_events')->fetchColumn();

$autoEventsBaseline = openAutoGeneratedCount($pdo, 'events');
$autoSoloBaseline = openAutoGeneratedCount($pdo, 'solo_events');
$openEventsTotal = (int) $pdo->query('SELECT COUNT(*) FROM events WHERE resolved = 0 AND application_deadline > UTC_TIMESTAMP()')->fetchColumn();
$openSoloTotal = (int) $pdo->query('SELECT COUNT(*) FROM solo_events WHERE resolved = 0 AND application_deadline > UTC_TIMESTAMP()')->fetchColumn();

$pdo->prepare("UPDATE game_config SET value = ? WHERE config_key = 'EVENT_TARGET_OPEN_COUNT'")->execute([$openEventsTotal + 2]);
$pdo->prepare("UPDATE game_config SET value = ? WHERE config_key = 'SOLO_LAUF_TARGET_OPEN_COUNT'")->execute([$openSoloTotal + 2]);

apiCall('GET', '/api/state', null, $alex['token']);
$autoEventsAfterFirst = openAutoGeneratedCount($pdo, 'events');
$autoSoloAfterFirst = openAutoGeneratedCount($pdo, 'solo_events');
check($autoEventsAfterFirst >= $autoEventsBaseline + 2, 'ensureOpenEvents() hat mindestens 2 neue Veranstaltungen angelegt, um den Zielwert zu erreichen');
check($autoSoloAfterFirst >= $autoSoloBaseline + 2, 'ensureOpenSoloLaeufe() hat mindestens 2 neue Solo-Läufe angelegt, um den Zielwert zu erreichen');

apiCall('GET', '/api/state', null, $alex['token']);
$autoEventsAfterSecond = openAutoGeneratedCount($pdo, 'events');
$autoSoloAfterSecond = openAutoGeneratedCount($pdo, 'solo_events');
check($autoEventsAfterSecond === $autoEventsAfterFirst, 'Zweiter Aufruf erzeugt KEINE weiteren Veranstaltungen (Zielwert bereits erreicht)');
check($autoSoloAfterSecond === $autoSoloAfterFirst, 'Zweiter Aufruf erzeugt KEINE weiteren Solo-Läufe (Zielwert bereits erreicht)');

$pdo->prepare("UPDATE game_config SET value = ? WHERE config_key = 'EVENT_TARGET_OPEN_COUNT'")->execute([$eventTargetBefore]);
$pdo->prepare("UPDATE game_config SET value = ? WHERE config_key = 'SOLO_LAUF_TARGET_OPEN_COUNT'")->execute([$soloTargetBefore]);

// --- Test 24: Admin - Solo-Läufe CRUD + autoGenerated-Kennzeichnung ---

echo "Test 24: Admin - Solo-Läufe CRUD\n";

$adminLoginSolo = apiCall('POST', '/api/admin/login', ['password' => $ADMIN_PASSWORD]);
$adminTokenSolo = $adminLoginSolo['body']['token'];

$adminSoloList = apiCall('GET', '/api/admin/solo-laeufe', null, $adminTokenSolo);
check($adminSoloList['status'] === 200, 'GET /api/admin/solo-laeufe liefert 200');
$ourSoloRow = null;
foreach ($adminSoloList['body']['soloLaeufe'] as $row) {
    if ((int) $row['id'] === $soloEventId) {
        $ourSoloRow = $row;
    }
}
check($ourSoloRow !== null && $ourSoloRow['applicationCount'] === 1, 'Admin-Liste zeigt korrekte applicationCount für den Testlauf aus Test 2c');

$rejectedHighQuality = apiCall('POST', '/api/admin/solo-laeufe/create', [
    'name' => 'Zu schwer', 'slotAt' => gmdate('Y-m-d\TH:i:s', time() + 7200),
    'applicationDeadline' => gmdate('Y-m-d\TH:i:s', time() + 3600), 'minEquipmentQuality' => 2,
], $adminTokenSolo);
check($rejectedHighQuality['status'] === 200, 'Admin-Erstellung mit minEquipmentQuality=2 wird NICHT abgelehnt, sondern auf 1 gedeckelt');
$createdHighQualityId = null;
$checkCreatedStmt = $pdo->query("SELECT id, min_equipment_quality FROM solo_events WHERE name = 'Zu schwer' ORDER BY id DESC LIMIT 1");
$createdRow = $checkCreatedStmt->fetch(PDO::FETCH_ASSOC);
check((int) $createdRow['min_equipment_quality'] === 1, 'minEquipmentQuality wurde serverseitig auf 1 gedeckelt');
$createdHighQualityId = (int) $createdRow['id'];

$deleteSoloResp = apiCall('POST', '/api/admin/solo-laeufe/delete', ['id' => $createdHighQualityId], $adminTokenSolo);
check($deleteSoloResp['status'] === 200, 'Admin kann Solo-Lauf löschen');

$adminEventsList = apiCall('GET', '/api/admin/events', null, $adminTokenSolo);
$hasAutoGeneratedEvent = false;
foreach ($adminEventsList['body']['events'] as $row) {
    if ($row['autoGenerated'] === true) {
        $hasAutoGeneratedEvent = true;
    }
}
check($hasAutoGeneratedEvent, 'GET /api/admin/events zeigt mindestens eine autoGenerated=true Veranstaltung');

// --- Test 25: Berichte-Feed ---

echo "Test 25: Berichte-Feed\n";

$berichteNoToken = apiCall('GET', '/api/berichte', null, null);
check($berichteNoToken['status'] === 401, 'Berichte-Feed ohne Token abgelehnt (401)');

$berichteA = apiCall('GET', '/api/berichte', null, $clubA['token']);
check($berichteA['status'] === 200, 'Berichte-Feed für Verein A liefert 200');

$seasonEntryA = null;
foreach ($berichteA['body']['berichte'] as $entry) {
    if ($entry['kind'] === 'season' && $entry['title'] === $seasonName) {
        $seasonEntryA = $entry;
    }
}
check($seasonEntryA !== null && $seasonEntryA['rankPosition'] === 1 && is_string($seasonEntryA['narrative']) && $seasonEntryA['narrative'] !== '',
    'Verein A sieht seinen eigenen Saison-Bericht mit Platz 1 und einem Erzähltext (schließt die in currentSeasonOverview() dokumentierte Lücke)');

$eventEntryA = null;
foreach ($berichteA['body']['berichte'] as $entry) {
    if ($entry['kind'] === 'club_event' && $entry['title'] === 'Saison-Event-A ' . $suffix) {
        $eventEntryA = $entry;
    }
}
check($eventEntryA !== null && $eventEntryA['outcome'] === 'won', 'Verein A sieht seinen eigenen gewonnenen Event-Bericht');

$berichteB = apiCall('GET', '/api/berichte', null, $clubB['token']);
$seasonEntryB = null;
foreach ($berichteB['body']['berichte'] as $entry) {
    if ($entry['kind'] === 'season' && $entry['title'] === $seasonName) {
        $seasonEntryB = $entry;
    }
}
check($seasonEntryB !== null && $seasonEntryB['rankPosition'] === 2,
    'Verein B sieht seinen eigenen Saison-Bericht mit Platz 2, nicht den Rang von Verein A');

$crossClubLeak = false;
foreach ($berichteB['body']['berichte'] as $entry) {
    if ($entry['kind'] === 'club_event' && $entry['title'] === 'Saison-Event-A ' . $suffix) {
        $crossClubLeak = true;
    }
}
check(!$crossClubLeak, 'Verein B sieht keine Event-Berichte von Verein A');

// Eigener Solo-Lauf-Bericht aus Test 2c ("Testlauf", von $alex bestanden) - ein anderer Spieler
// (Verein A's Obmann) darf diesen Eintrag nicht sehen.
$soloLeaked = false;
foreach ($berichteA['body']['berichte'] as $entry) {
    if ($entry['kind'] === 'solo_lauf' && $entry['title'] === 'Testlauf') {
        $soloLeaked = true;
    }
}
check(!$soloLeaked, 'Spieler sieht keine fremden Solo-Lauf-Berichte');

$berichteAlex = apiCall('GET', '/api/berichte', null, $alex['token']);
$ownSoloEntry = null;
foreach ($berichteAlex['body']['berichte'] as $entry) {
    if ($entry['kind'] === 'solo_lauf' && $entry['title'] === 'Testlauf') {
        $ownSoloEntry = $entry;
    }
}
check($ownSoloEntry !== null && $ownSoloEntry['status'] === 'completed', 'Alex sieht seinen eigenen bestandenen Solo-Lauf-Bericht');

// Kappung: 60 zusätzliche event_results-Zeilen für Verein A einfügen, prüfen dass der Feed
// trotzdem höchstens 50 Einträge liefert.
for ($i = 0; $i < 60; $i++) {
    $pdo->prepare(
        "INSERT INTO event_results (event_id, club_id, outcome, reward_credits_awarded, reward_reputation_awarded)
         VALUES (?, ?, 'won', 1, 1)"
    )->execute([$eventAId, $clubAId]);
}
$berichteCapped = apiCall('GET', '/api/berichte', null, $clubA['token']);
check(count($berichteCapped['body']['berichte']) <= 50, 'Berichte-Feed liefert höchstens 50 Einträge');
$pdo->prepare("DELETE FROM event_results WHERE event_id = ? AND club_id = ? AND reward_credits_awarded = 1 AND reward_reputation_awarded = 1")
    ->execute([$eventAId, $clubAId]);

// --- Test 26: Kasse-Sofortkauf in der Werkstatt ---

echo "Test 26: Kasse-Sofortkauf (buyClubEquipmentWithCredits)\n";

$pdo->prepare('UPDATE clubs SET credits = 500 WHERE id = ?')->execute([$clubId]);
$equipmentBeforeCount = (int) $pdo->query("SELECT COUNT(*) FROM club_equipment WHERE club_id = {$clubId}")->fetchColumn();

$buyCredits = apiCall('POST', '/api/workshop/buy-credits', ['equipmentTypeId' => 1, 'qualityLevel' => 1], $alex['token']);
check($buyCredits['status'] === 200, 'Sofortkauf mit ausreichend Kasse angenommen');

$costRow = $pdo->query('SELECT cost_credits FROM equipment_levels WHERE equipment_type_id = 1 AND quality_level = 1')->fetch(PDO::FETCH_ASSOC);
$creditsAfterStmt = $pdo->prepare('SELECT credits FROM clubs WHERE id = ?');
$creditsAfterStmt->execute([$clubId]);
check((int) $creditsAfterStmt->fetchColumn() === 500 - (int) $costRow['cost_credits'], 'Kasse exakt um cost_credits reduziert');

$equipmentAfterCount = (int) $pdo->query("SELECT COUNT(*) FROM club_equipment WHERE club_id = {$clubId}")->fetchColumn();
check($equipmentAfterCount === $equipmentBeforeCount + 1, 'Neue club_equipment-Zeile sofort vorhanden (keine Warteschlange)');

$pdo->prepare('UPDATE clubs SET credits = 0 WHERE id = ?')->execute([$clubId]);
$buyCreditsNoFunds = apiCall('POST', '/api/workshop/buy-credits', ['equipmentTypeId' => 1, 'qualityLevel' => 1], $alex['token']);
check($buyCreditsNoFunds['status'] === 422, 'Sofortkauf ohne ausreichend Kasse abgelehnt (422)');
$equipmentAfterRejectCount = (int) $pdo->query("SELECT COUNT(*) FROM club_equipment WHERE club_id = {$clubId}")->fetchColumn();
check($equipmentAfterRejectCount === $equipmentAfterCount, 'Kein neues Ausrüstungsstück bei abgelehntem Kauf');

// --- Test 27: Verbrauchsgegenstände (Eilauftrag, Vorbereitungs-Trank) ---

echo "Test 27: Verbrauchsgegenstände\n";

$pdo->prepare('UPDATE clubs SET credits = 500, holz = 500, fell = 500, metall = 500, pigment = 500 WHERE id = ?')->execute([$clubId]);

// Eilauftrag: echten Werkstatt-Auftrag einreihen, dann sofort abschließen lassen.
$queueResp = apiCall('POST', '/api/workshop/queue', ['equipmentTypeId' => 2, 'qualityLevel' => 1, 'quantity' => 1], $alex['token']);
check($queueResp['status'] === 200, 'Werkstattauftrag eingereiht');
$queueCountBefore = (int) $pdo->query("SELECT COUNT(*) FROM workshop_queue WHERE club_id = {$clubId}")->fetchColumn();
check($queueCountBefore >= 1, 'Werkstattauftrag existiert in der Warteschlange');

$buyEilauftrag = apiCall('POST', '/api/club/consumables/buy', ['itemKey' => 'eilauftrag'], $alex['token']);
check($buyEilauftrag['status'] === 200, 'Eilauftrag gekauft');

$fellBeforeCount = (int) $pdo->query("SELECT COUNT(*) FROM club_equipment WHERE club_id = {$clubId} AND equipment_type_id = 2")->fetchColumn();

$useEilauftrag = apiCall('POST', '/api/club/consumables/eilauftrag', [], $alex['token']);
check($useEilauftrag['status'] === 200, 'Eilauftrag eingesetzt');

$queueCountAfter = (int) $pdo->query("SELECT COUNT(*) FROM workshop_queue WHERE club_id = {$clubId}")->fetchColumn();
check($queueCountAfter === $queueCountBefore - 1, 'Werkstattauftrag sofort aus der Warteschlange entfernt');
$fellEquipmentAfterCount = (int) $pdo->query("SELECT COUNT(*) FROM club_equipment WHERE club_id = {$clubId} AND equipment_type_id = 2")->fetchColumn();
check($fellEquipmentAfterCount === $fellBeforeCount + 1, 'Fell-Ausrüstung aus dem Eilauftrag sofort in club_equipment vorhanden');

$eilauftragQtyStmt = $pdo->prepare("SELECT quantity FROM club_inventory WHERE club_id = ? AND item_key = 'eilauftrag'");
$eilauftragQtyStmt->execute([$clubId]);
check((int) $eilauftragQtyStmt->fetchColumn() === 0, 'Eilauftrag-Bestand nach Einsatz auf 0');

// Vorbereitungs-Trank: kaufen, mit Flag bewerben, Bestand + preparation_bonus prüfen.
$potionEventInsert = $pdo->prepare(
    "INSERT INTO events (name, tier, slot_at, application_deadline, min_members, min_equipment_quality, max_winners, reward_credits, reward_reputation)
     VALUES ('Trank-Testevent', 1, UTC_TIMESTAMP() + INTERVAL 1 DAY, UTC_TIMESTAMP() + INTERVAL 1 DAY, 1, 0, 1, 10, 5)"
);
$potionEventInsert->execute();
$potionEventId = (int) $pdo->lastInsertId();

$buyPotion = apiCall('POST', '/api/club/consumables/buy', ['itemKey' => 'vorbereitungstrank'], $alex['token']);
check($buyPotion['status'] === 200, 'Vorbereitungs-Trank gekauft');

$applyWithPotion = apiCall('POST', '/api/events/apply', ['eventId' => $potionEventId, 'usePreparationBoost' => true], $alex['token']);
check($applyWithPotion['status'] === 200, 'Bewerbung mit Vorbereitungs-Trank angenommen');

$potionQtyStmt = $pdo->prepare("SELECT quantity FROM club_inventory WHERE club_id = ? AND item_key = 'vorbereitungstrank'");
$potionQtyStmt->execute([$clubId]);
check((int) $potionQtyStmt->fetchColumn() === 0, 'Vorbereitungs-Trank-Bestand nach Bewerbung auf 0');

$potionBonusConfig = (int) $pdo->query("SELECT value FROM game_config WHERE config_key = 'EVENT_PREP_POTION_BONUS'")->fetchColumn();
$appBonusStmt = $pdo->prepare('SELECT preparation_bonus FROM event_applications WHERE event_id = ? AND club_id = ?');
$appBonusStmt->execute([$potionEventId, $clubId]);
check((int) $appBonusStmt->fetchColumn() === $potionBonusConfig, 'event_applications.preparation_bonus entspricht dem konfigurierten Trank-Bonus');

// Erneute Bewerbung MIT Trank-Flag, aber ohne Bestand (schon verbraucht) -> die Bestandsprüfung
// greift VOR dem eigentlichen INSERT, daher 422 statt 409 - kein negativer Verbrauch.
$applyAgainWithPotion = apiCall('POST', '/api/events/apply', ['eventId' => $potionEventId, 'usePreparationBoost' => true], $alex['token']);
check($applyAgainWithPotion['status'] === 422, 'Erneute Bewerbung mit Trank-Flag ohne Bestand abgelehnt (422, Bestandsprüfung vor Doppelbewerbungs-Prüfung)');
$potionQtyStmt->execute([$clubId]);
check((int) $potionQtyStmt->fetchColumn() === 0, 'Trank-Bestand bleibt bei 0, kein negativer Verbrauch');

// Doppelbewerbung OHNE Trank-Flag erreicht den eigentlichen INSERT und wird dort korrekt als
// Doppelbewerbung abgelehnt (409) - unabhängig vom Trank-Mechanismus.
$applyAgainNoPotion = apiCall('POST', '/api/events/apply', ['eventId' => $potionEventId], $alex['token']);
check($applyAgainNoPotion['status'] === 409, 'Doppelbewerbung ohne Trank-Flag weiterhin als Doppelbewerbung abgelehnt (409)');

$pdo->prepare('DELETE FROM events WHERE id = ?')->execute([$potionEventId]);

// --- Test 28: Vereins-Kosmetik (Banner + Vereinsfarbe) ---

echo "Test 28: Vereins-Kosmetik\n";

$pdo->prepare('UPDATE clubs SET credits = 500 WHERE id = ?')->execute([$clubId]);

$buyBanner = apiCall('POST', '/api/club/banner/buy', ['bannerKey' => 'gipfelkreuz'], $alex['token']);
check($buyBanner['status'] === 200, 'Banner gekauft');
$ownedBannerStmt = $pdo->prepare("SELECT 1 FROM club_owned_banners WHERE club_id = ? AND banner_key = 'gipfelkreuz'");
$ownedBannerStmt->execute([$clubId]);
check($ownedBannerStmt->fetch() !== false, 'club_owned_banners-Zeile angelegt');

$bannerCreditsStmt = $pdo->prepare('SELECT credits FROM clubs WHERE id = ?');
$bannerCreditsStmt->execute([$clubId]);
$bannerCostRow = $pdo->query("SELECT cost_credits FROM club_banners WHERE banner_key = 'gipfelkreuz'")->fetch(PDO::FETCH_ASSOC);
check((int) $bannerCreditsStmt->fetchColumn() === 500 - (int) $bannerCostRow['cost_credits'], 'Kasse exakt um Banner-Preis reduziert');

$buyBannerAgain = apiCall('POST', '/api/club/banner/buy', ['bannerKey' => 'gipfelkreuz'], $alex['token']);
check($buyBannerAgain['status'] === 409, 'Gleiches Banner zweimal kaufen abgelehnt (409)');

$selectBanner = apiCall('POST', '/api/club/banner/select', ['bannerKey' => 'gipfelkreuz'], $alex['token']);
check($selectBanner['status'] === 200, 'Gekauftes Banner ausgewählt');
$bannerKeyStmt = $pdo->prepare('SELECT banner_key FROM clubs WHERE id = ?');
$bannerKeyStmt->execute([$clubId]);
check($bannerKeyStmt->fetchColumn() === 'gipfelkreuz', 'clubs.banner_key gesetzt');

$selectUnownedBanner = apiCall('POST', '/api/club/banner/select', ['bannerKey' => 'flammenkranz'], $alex['token']);
check($selectUnownedBanner['status'] === 403, 'Nicht gekauftes Banner auswählen abgelehnt (403)');
$bannerKeyStmt->execute([$clubId]);
check($bannerKeyStmt->fetchColumn() === 'gipfelkreuz', 'clubs.banner_key unverändert nach abgelehntem Auswahlversuch');

$setColorOk = apiCall('POST', '/api/club/accent-color', ['color' => '#3a7bd5'], $alex['token']);
check($setColorOk['status'] === 200, 'Gültiger Hex-Farbwert angenommen');
$colorStmt = $pdo->prepare('SELECT accent_color FROM clubs WHERE id = ?');
$colorStmt->execute([$clubId]);
check($colorStmt->fetchColumn() === '#3a7bd5', 'clubs.accent_color gespeichert');

$setColorBad = apiCall('POST', '/api/club/accent-color', ['color' => 'red'], $alex['token']);
check($setColorBad['status'] === 422, 'Ungültiger Farbwert abgelehnt (422)');
$colorStmt->execute([$clubId]);
check($colorStmt->fetchColumn() === '#3a7bd5', 'clubs.accent_color unverändert nach abgelehntem Versuch');

$setColorNull = apiCall('POST', '/api/club/accent-color', ['color' => null], $alex['token']);
check($setColorNull['status'] === 200, 'Farbe auf null setzen angenommen');
$colorStmt->execute([$clubId]);
check($colorStmt->fetchColumn() === null, 'clubs.accent_color gelöscht');

// --- Test 29: Kleiderschrank - persönliche Ausrüstung an-/ausziehen ---

echo "Test 29: Kleiderschrank - persönliches An-/Ausziehen\n";

$wardrobePlayer = registerPlayer($createdDeviceIds, 'wardrobe');
$pdo->prepare('UPDATE players SET holz = 500, fell = 500, metall = 500, pigment = 500, last_gather_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE device_id = ?')
    ->execute([$wardrobePlayer['deviceId']]);

$craftFirst = apiCall('POST', '/api/personal/craft', ['equipmentTypeId' => 1], $wardrobePlayer['token']);
check($craftFirst['status'] === 200, 'Erste Maske gebastelt');
$craftSecond = apiCall('POST', '/api/personal/craft', ['equipmentTypeId' => 1], $wardrobePlayer['token']);
check($craftSecond['status'] === 200, 'Zweite Maske gebastelt');

$wardrobePlayerIdStmt = $pdo->prepare('SELECT id FROM players WHERE device_id = ?');
$wardrobePlayerIdStmt->execute([$wardrobePlayer['deviceId']]);
$wardrobePlayerId = (int) $wardrobePlayerIdStmt->fetchColumn();

$equippedCountStmt = $pdo->prepare('SELECT COUNT(*) FROM player_equipment WHERE player_id = ? AND equipment_type_id = 1 AND is_equipped = 1');
$equippedCountStmt->execute([$wardrobePlayerId]);
check((int) $equippedCountStmt->fetchColumn() === 1, 'Nach dem Basteln ist genau eine Maske angezogen (die erste, automatisch)');

$maskRowsStmt = $pdo->prepare('SELECT id, is_equipped FROM player_equipment WHERE player_id = ? AND equipment_type_id = 1 ORDER BY id ASC');
$maskRowsStmt->execute([$wardrobePlayerId]);
$maskRows = $maskRowsStmt->fetchAll(PDO::FETCH_ASSOC);
check((int) $maskRows[0]['is_equipped'] === 1 && (int) $maskRows[1]['is_equipped'] === 0, 'Die zuerst gebastelte Maske ist angezogen, die zweite nicht');

$equipSecond = apiCall('POST', '/api/personal/equipment/equip', ['playerEquipmentId' => $maskRows[1]['id']], $wardrobePlayer['token']);
check($equipSecond['status'] === 200, 'Zweite Maske anziehen angenommen');
$maskRowsStmt->execute([$wardrobePlayerId]);
$maskRowsAfter = $maskRowsStmt->fetchAll(PDO::FETCH_ASSOC);
check((int) $maskRowsAfter[0]['is_equipped'] === 0 && (int) $maskRowsAfter[1]['is_equipped'] === 1,
    'Anziehen der zweiten Maske zieht automatisch die erste aus (Exklusivität je Art)');

$unequipSecond = apiCall('POST', '/api/personal/equipment/unequip', ['playerEquipmentId' => $maskRows[1]['id']], $wardrobePlayer['token']);
check($unequipSecond['status'] === 200, 'Ausziehen angenommen');
$maskRowsStmt->execute([$wardrobePlayerId]);
$maskRowsAfterUnequip = $maskRowsStmt->fetchAll(PDO::FETCH_ASSOC);
check((int) $maskRowsAfterUnequip[0]['is_equipped'] === 0 && (int) $maskRowsAfterUnequip[1]['is_equipped'] === 0,
    'Nach dem Ausziehen ist keine Maske dieser Art mehr angezogen (kein stilles Zurück-Anziehen der ersten)');

$stateWardrobe = apiCall('GET', '/api/state', null, $wardrobePlayer['token']);
check(isset($stateWardrobe['body']['personal']['equipment'][0]['isEquipped']), 'state() liefert isEquipped je Ausrüstungszeile');

// Eigentums-Grenze: fremde player_equipment-ID an-/auszuziehen versuchen.
$foreignEquip = apiCall('POST', '/api/personal/equipment/equip', ['playerEquipmentId' => $maskRows[0]['id']], $alex['token']);
check($foreignEquip['status'] === 403, 'Fremde Ausrüstung anziehen abgelehnt (403)');

// Gate-Regressionstest: Maske+Fell basteln, beide ausziehen, trotzdem Verein gründen können
// (beweist, dass die Eignungsprüfung weiterhin ANY-owned ist, nicht an is_equipped gekoppelt).
$craftFell = apiCall('POST', '/api/personal/craft', ['equipmentTypeId' => 2], $wardrobePlayer['token']);
check($craftFell['status'] === 200, 'Fell gebastelt');
$allWardrobeStmt = $pdo->prepare('SELECT id FROM player_equipment WHERE player_id = ?');
$allWardrobeStmt->execute([$wardrobePlayerId]);
foreach ($allWardrobeStmt->fetchAll(PDO::FETCH_COLUMN) as $itemId) {
    apiCall('POST', '/api/personal/equipment/unequip', ['playerEquipmentId' => (int) $itemId], $wardrobePlayer['token']);
}
$foundDespiteUnequipped = apiCall('POST', '/api/club/found', ['name' => 'Kleiderschrank-Testverein ' . bin2hex(random_bytes(2))], $wardrobePlayer['token']);
check($foundDespiteUnequipped['status'] === 403, 'Ohne bestandenen Solo-Lauf weiterhin 403 (unabhängige Prüfung)');
$pdo->prepare('UPDATE players SET completed_solo_lauf = 1 WHERE id = ?')->execute([$wardrobePlayerId]);
$foundDespiteUnequipped2 = apiCall('POST', '/api/club/found', ['name' => 'Kleiderschrank-Testverein ' . bin2hex(random_bytes(2))], $wardrobePlayer['token']);
check($foundDespiteUnequipped2['status'] === 200,
    'Vereinsgründung gelingt trotz ausgezogener Maske+Fell - Eignungsprüfung bleibt ANY-owned, nicht an is_equipped gekoppelt');

// --- Test 30: Kleiderschrank - Selbstbedienung bei Vereins-Ausrüstung ---

echo "Test 30: Kleiderschrank - Selbstbedienung (Mitglieder dürfen sich selbst ausrüsten)\n";

$wardrobeClubIdStmt = $pdo->prepare('SELECT id FROM clubs WHERE obmann_player_id = ?');
$wardrobeClubIdStmt->execute([$wardrobePlayerId]);
$wardrobeClubId = (int) $wardrobeClubIdStmt->fetchColumn();

$memberA = registerPlayer($createdDeviceIds, 'wardrobeA');
giveStarterGear($pdo, $memberA['deviceId']);
apiCall('POST', '/api/club/apply', ['clubId' => $wardrobeClubId, 'requestedRole' => 'treiber'], $memberA['token']);
$pendingA = apiCall('GET', '/api/state', null, $wardrobePlayer['token']);
$appIdA = $pendingA['body']['applications'][0]['id'];
apiCall('POST', '/api/club/applications/decide', ['applicationId' => $appIdA, 'accept' => true], $wardrobePlayer['token']);

$memberB = registerPlayer($createdDeviceIds, 'wardrobeB');
giveStarterGear($pdo, $memberB['deviceId']);
apiCall('POST', '/api/club/apply', ['clubId' => $wardrobeClubId, 'requestedRole' => 'treiber'], $memberB['token']);
$pendingB = apiCall('GET', '/api/state', null, $wardrobePlayer['token']);
$appIdB = $pendingB['body']['applications'][0]['id'];
apiCall('POST', '/api/club/applications/decide', ['applicationId' => $appIdB, 'accept' => true], $wardrobePlayer['token']);

$memberAStateStmt = apiCall('GET', '/api/state', null, $memberA['token']);
$memberAMembershipId = (int) $memberAStateStmt['body']['membership']['id'];
$memberBStateStmt = apiCall('GET', '/api/state', null, $memberB['token']);
$memberBMembershipId = (int) $memberBStateStmt['body']['membership']['id'];

// Freie (unzugewiesene) Ausrüstung im Pool anlegen.
$pdo->prepare('INSERT INTO club_equipment (club_id, equipment_type_id, quality_level, assigned_member_id) VALUES (?, 3, 1, NULL)')
    ->execute([$wardrobeClubId]);
$freeItemId = (int) $pdo->lastInsertId();

$claimFree = apiCall('POST', '/api/equipment/assign', ['equipmentId' => $freeItemId, 'memberId' => $memberAMembershipId], $memberA['token']);
check($claimFree['status'] === 200, 'Mitglied A beansprucht unzugewiesene Ausrüstung erfolgreich (200)');

$stealAttempt = apiCall('POST', '/api/equipment/assign', ['equipmentId' => $freeItemId, 'memberId' => $memberBMembershipId], $memberB['token']);
check($stealAttempt['status'] === 403, 'Mitglied B darf A zugewiesene Ausrüstung nicht an sich reißen (403)');

$assignedCheckStmt = $pdo->prepare('SELECT assigned_member_id FROM club_equipment WHERE id = ?');
$assignedCheckStmt->execute([$freeItemId]);
check((int) $assignedCheckStmt->fetchColumn() === $memberAMembershipId, 'Zuweisung bleibt bei A nach fehlgeschlagenem Diebstahlversuch');

$takeOff = apiCall('POST', '/api/equipment/assign', ['equipmentId' => $freeItemId, 'memberId' => null], $memberA['token']);
check($takeOff['status'] === 200, 'Mitglied A kann eigene Ausrüstung wieder ausziehen (200)');
$assignedCheckStmt->execute([$freeItemId]);
check($assignedCheckStmt->fetchColumn() === null, 'Ausrüstung ist nach dem Ausziehen wieder unzugewiesen');

$obmannOverride = apiCall('POST', '/api/equipment/assign', ['equipmentId' => $freeItemId, 'memberId' => $memberBMembershipId], $wardrobePlayer['token']);
check($obmannOverride['status'] === 200, 'Obmann kann weiterhin frei jede Ausrüstung zuweisen (unveränderte volle Umverteilungsmacht)');
$assignedCheckStmt->execute([$freeItemId]);
check((int) $assignedCheckStmt->fetchColumn() === $memberBMembershipId, 'Obmann-Zuweisung an B erfolgreich');

$nonMemberPlayer = registerPlayer($createdDeviceIds, 'nonmember');
$nonMemberAssign = apiCall('POST', '/api/equipment/assign', ['equipmentId' => $freeItemId, 'memberId' => null], $nonMemberPlayer['token']);
check($nonMemberAssign['status'] === 403, 'Spieler ohne eigenen Verein kann keine Vereins-Ausrüstung zuweisen (403)');

// --- Aufräumen -------------------------------------------------------------------------------

if ($createdDeviceIds !== []) {
    $idPh = implode(',', array_fill(0, count($createdDeviceIds), '?'));
    $playerIdsStmt = $pdo->prepare("SELECT id FROM players WHERE device_id IN ($idPh)");
    $playerIdsStmt->execute($createdDeviceIds);
    $playerIds = $playerIdsStmt->fetchAll(PDO::FETCH_COLUMN);

    if ($playerIds !== []) {
        $pIdPh = implode(',', array_fill(0, count($playerIds), '?'));
        // clubs/club_members/applications/club_equipment/workshop_queue/training_queue/
        // event_applications/event_results/user_tokens hängen alle per FK ON DELETE CASCADE an
        // players oder clubs - das Löschen der Testspieler und ihrer Vereine räumt automatisch mit.
        $pdo->prepare("DELETE FROM clubs WHERE obmann_player_id IN ($pIdPh)")->execute($playerIds);
        $pdo->prepare("DELETE FROM players WHERE id IN ($pIdPh)")->execute($playerIds);
    }
}
$pdo->prepare('DELETE FROM events WHERE id = ?')->execute([$eventId]);
$pdo->prepare('DELETE FROM seasons WHERE id = ?')->execute([$seasonId]);
$pdo->prepare('DELETE FROM events WHERE id IN (?, ?, ?)')->execute([$eventAId, $eventBId, $finaleId]);
// solo_events hat keine FK zu players - die in Test 2c/2d manuell per SQL eingefügten Zeilen
// räumen sich beim Löschen der Testspieler NICHT automatisch mit auf (solo_event_applications
// dagegen schon, via ON DELETE CASCADE zu players).
$pdo->prepare('DELETE FROM solo_events WHERE id IN (?, ?, ?)')->execute([$soloEventId, $soloEventId2, $soloEventId3]);
// Während Test 23 automatisch erzeugte Veranstaltungen/Solo-Läufe - nur die in DIESEM Testlauf
// neu entstandenen (id > Baseline), nicht bereits vorher auf dem geteilten Dev-Server vorhandene.
$pdo->prepare('DELETE FROM events WHERE auto_generated = 1 AND id > ?')->execute([$autoGenEventIdBaseline]);
$pdo->prepare('DELETE FROM solo_events WHERE auto_generated = 1 AND id > ?')->execute([$autoGenSoloIdBaseline]);
// Admin-Tokens aus Test 13 räumen sich nicht von selbst auf (kein FK zu Testspielern) - alle
// aus diesem Lauf erzeugten Tokens einfach komplett leeren, unkritisch in der Dev-DB.
$pdo->exec('DELETE FROM admin_tokens');

echo "\n" . ($failures === 0 ? "Alle Tests bestanden.\n" : "{$failures} Test(s) fehlgeschlagen.\n");
exit($failures === 0 ? 0 : 1);
