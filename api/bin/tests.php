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

// Gibt einem Spieler direkt per DB eine einfache Maske+Fell - für Tests, die NICHT die
// Sammel-/Bastel-Schleife selbst prüfen, sondern nur schnell einen spielbereiten Spieler
// brauchen (die Schleife selbst hat ihren eigenen Test, siehe Test 2).
function giveStarterGear(PDO $pdo, string $deviceId): void
{
    $playerIdStmt = $pdo->prepare('SELECT id FROM players WHERE device_id = ?');
    $playerIdStmt->execute([$deviceId]);
    $playerId = (int) $playerIdStmt->fetchColumn();
    $pdo->prepare('INSERT INTO player_equipment (player_id, equipment_type_id, quality_level) VALUES (?, 1, 1), (?, 2, 1)')
        ->execute([$playerId, $playerId]);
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

$gatherHolz = apiCall('POST', '/api/personal/gather', ['material' => 'holz'], $alex['token']);
check($gatherHolz['status'] === 200, 'Holz gesammelt');
$gatherAgain = apiCall('POST', '/api/personal/gather', ['material' => 'holz'], $alex['token']);
check($gatherAgain['status'] === 429, 'Sammeln während Abklingzeit abgelehnt (429)');

// Abklingzeit per DB überspringen statt in jedem Testlauf echt zu warten.
$pdo->prepare("UPDATE players SET last_gather_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR, holz = 100, fell = 100, metall = 100, pigment = 100
               WHERE device_id = ?")->execute([$alex['deviceId']]);

$craftMaske = apiCall('POST', '/api/personal/craft', ['equipmentTypeId' => 1], $alex['token']);
check($craftMaske['status'] === 200, 'Eigene Holzmaske gebastelt');
$craftFell = apiCall('POST', '/api/personal/craft', ['equipmentTypeId' => 2], $alex['token']);
check($craftFell['status'] === 200, 'Eigenes Fellgewand gebastelt');

$stateAfterCraft = apiCall('GET', '/api/state', null, $alex['token']);
check($stateAfterCraft['body']['personal']['hasMaskeAndFell'] === true, 'state() zeigt hasMaskeAndFell=true');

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

echo "Test 4: Mitglieder-Obergrenze (Level 1 -> Cap 4)\n";
$fillers = [];
$accepted = 1; // Lyra zählt schon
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
check($accepted === 4, "Verein hat genau 4 Mitglieder aufgenommen (Cap erreicht, war: $accepted)");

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
    "INSERT INTO events (name, tier, slot_at, application_deadline, min_members, min_equipment_quality, max_winners, reward_credits, reward_reputation)
     VALUES ('Testumzug', 1, UTC_TIMESTAMP() + INTERVAL 1 DAY, UTC_TIMESTAMP() + INTERVAL 1 MINUTE, 1, 1, 1, 100, 10)"
)->execute();
$eventId = (int) $pdo->lastInsertId();

// Alex' Verein erfüllt die Anforderungen (Mitglieder + Holzmaske Q1 aus Test 5).
$applyEvent1 = apiCall('POST', '/api/events/apply', ['eventId' => $eventId], $alex['token']);
check($applyEvent1['status'] === 200, 'Alex\' Verein bewirbt sich erfolgreich für die Veranstaltung');

// Bobs Verein braucht ebenfalls Mitglieder + Ausrüstung, sonst scheitert die Bewerbung schon an
// der Eignungsprüfung, nicht an der Auslosung - für den Test künstlich per DB ausgestattet.
$bobClubStmt = $pdo->prepare('SELECT id FROM clubs WHERE obmann_player_id = (SELECT id FROM players WHERE device_id = ?)');
$bobClubStmt->execute([$bob['deviceId']]);
$bobClubId = (int) $bobClubStmt->fetchColumn();
$pdo->prepare("INSERT INTO club_members (club_id, player_id, role) VALUES (?, (SELECT id FROM players WHERE device_id = ?), 'treiber')")
    ->execute([$bobClubId, $bob['deviceId']]);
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
$winnerCreditsStmt = $pdo->prepare('SELECT credits, reputation FROM clubs WHERE id = ?');
$winnerCreditsStmt->execute([$winnerClubId]);
$winnerClub = $winnerCreditsStmt->fetch(PDO::FETCH_ASSOC);
check((int) $winnerClub['reputation'] === 10, 'Gewinner-Verein hat die Ansehen-Belohnung gutgeschrieben');

$eventResolvedStmt = $pdo->prepare('SELECT resolved FROM events WHERE id = ?');
$eventResolvedStmt->execute([$eventId]);
check((int) $eventResolvedStmt->fetchColumn() === 1, 'Veranstaltung ist jetzt als aufgelöst markiert');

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

echo "\n" . ($failures === 0 ? "Alle Tests bestanden.\n" : "{$failures} Test(s) fehlgeschlagen.\n");
exit($failures === 0 ? 0 : 1);
