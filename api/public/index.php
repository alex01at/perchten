<?php

declare(strict_types=1);

// CORS MUSS als Allererstes passieren, noch vor Auth/Routing - sonst bekommen Fehlerantworten
// (401/404/422) keine CORS-Header und der Browser zeigt nur einen nichtssagenden
// "Network Error" statt der echten Fehlermeldung.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Response.php';
require __DIR__ . '/../src/Router.php';
require __DIR__ . '/../src/Auth.php';
require __DIR__ . '/../src/AdminAuth.php';
require __DIR__ . '/../src/GameConfig.php';
require __DIR__ . '/../src/GameEngine.php';
require __DIR__ . '/../src/Admin.php';

$pdo = Database::connection();
$router = new Router();

$requirePlayer = fn (): array => Auth::requirePlayer($pdo);
$requireAdmin = function () use ($pdo): void { AdminAuth::requireAdmin($pdo); };

$router->post('/api/register', function (array $body) use ($pdo) {
    $deviceId = (string) ($body['deviceId'] ?? '');
    $username = (string) ($body['username'] ?? '');
    $gender = (string) ($body['gender'] ?? '');
    Response::json(Auth::register($pdo, $deviceId, $username, $gender));
});

$router->get('/api/state', function () use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    Response::json(GameEngine::state($pdo, $player));
});

$router->post('/api/club/found', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $name = (string) ($body['name'] ?? '');
    Response::json(GameEngine::foundClub($pdo, (int) $player['id'], $name));
});

$router->post('/api/club/apply', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $clubId = (int) ($body['clubId'] ?? 0);
    $requestedRole = (string) ($body['requestedRole'] ?? '');
    Response::json(GameEngine::applyToClub($pdo, (int) $player['id'], $clubId, $requestedRole));
});

$router->post('/api/personal/chop/start', function () use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    Response::json(GameEngine::startChopRound($pdo, (int) $player['id']));
});

$router->post('/api/personal/chop/swing', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $clientElapsedSeconds = isset($body['clientElapsedSeconds']) ? (float) $body['clientElapsedSeconds'] : null;
    Response::json(GameEngine::swingChop($pdo, (int) $player['id'], $clientElapsedSeconds));
});

$router->post('/api/personal/fell/start', function () use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    Response::json(GameEngine::startFellRound($pdo, (int) $player['id']));
});

$router->post('/api/personal/fell/finish', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $spotsCleared = (int) ($body['spotsCleared'] ?? 0);
    Response::json(GameEngine::finishFellRound($pdo, (int) $player['id'], $spotsCleared));
});

$router->post('/api/personal/forge/start', function () use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    Response::json(GameEngine::startForgeRound($pdo, (int) $player['id']));
});

$router->post('/api/personal/forge/bellows', function () use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    Response::json(GameEngine::bellowsForge($pdo, (int) $player['id']));
});

$router->post('/api/personal/forge/hammer', function () use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    Response::json(GameEngine::hammerForge($pdo, (int) $player['id']));
});

$router->post('/api/personal/colormatch/start', function () use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    Response::json(GameEngine::startColorMatch($pdo, (int) $player['id']));
});

$router->post('/api/personal/colormatch/submit', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $taps = array_map('intval', $body['taps'] ?? []);
    Response::json(GameEngine::submitColorMatchRound($pdo, (int) $player['id'], $taps));
});

$router->post('/api/personal/craft', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $equipmentTypeId = (int) ($body['equipmentTypeId'] ?? 0);
    Response::json(GameEngine::personalCraft($pdo, (int) $player['id'], $equipmentTypeId));
});

$router->post('/api/personal/equipment/equip', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $playerEquipmentId = (int) ($body['playerEquipmentId'] ?? 0);
    Response::json(GameEngine::setPersonalEquipped($pdo, (int) $player['id'], $playerEquipmentId, true));
});

$router->post('/api/personal/equipment/unequip', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $playerEquipmentId = (int) ($body['playerEquipmentId'] ?? 0);
    Response::json(GameEngine::setPersonalEquipped($pdo, (int) $player['id'], $playerEquipmentId, false));
});

$router->post('/api/mask/variant', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    Response::json(GameEngine::setMaskVariant(
        $pdo, (int) $player['id'],
        (string) ($body['slot'] ?? ''),
        isset($body['variantKey']) ? (string) $body['variantKey'] : null
    ));
});

$router->post('/api/mask/transform', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    Response::json(GameEngine::setMaskTransform(
        $pdo, (int) $player['id'],
        (string) ($body['slot'] ?? ''),
        (string) ($body['variantKey'] ?? ''),
        (float) ($body['offsetX'] ?? 0),
        (float) ($body['offsetY'] ?? 0),
        (float) ($body['rotation'] ?? 0),
        (float) ($body['scale'] ?? 1),
        isset($body['color']) ? (string) $body['color'] : null
    ));
});

$router->post('/api/club/applications/decide', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $applicationId = (int) ($body['applicationId'] ?? 0);
    $accept = (bool) ($body['accept'] ?? false);
    Response::json(GameEngine::decideApplication($pdo, (int) $player['id'], $applicationId, $accept));
});

$router->post('/api/club/member-permission', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $memberId = (int) ($body['memberId'] ?? 0);
    $permission = (string) ($body['permission'] ?? '');
    Response::json(GameEngine::setMemberPermission($pdo, (int) $player['id'], $memberId, $permission));
});

$router->post('/api/workshop/queue', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $equipmentTypeId = (int) ($body['equipmentTypeId'] ?? 0);
    $qualityLevel = (int) ($body['qualityLevel'] ?? 0);
    $quantity = (int) ($body['quantity'] ?? 1);
    Response::json(GameEngine::queueWorkshopItem($pdo, (int) $player['id'], $equipmentTypeId, $qualityLevel, $quantity));
});

$router->post('/api/workshop/buy-credits', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $equipmentTypeId = (int) ($body['equipmentTypeId'] ?? 0);
    $qualityLevel = (int) ($body['qualityLevel'] ?? 0);
    Response::json(GameEngine::buyClubEquipmentWithCredits($pdo, (int) $player['id'], $equipmentTypeId, $qualityLevel));
});

$router->post('/api/equipment/assign', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $equipmentId = (int) ($body['equipmentId'] ?? 0);
    $memberId = isset($body['memberId']) ? (int) $body['memberId'] : null;
    Response::json(GameEngine::assignEquipment($pdo, (int) $player['id'], $equipmentId, $memberId));
});

$router->post('/api/training/queue', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $memberId = (int) ($body['memberId'] ?? 0);
    Response::json(GameEngine::queueTraining($pdo, (int) $player['id'], $memberId));
});

$router->post('/api/events/apply', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $eventId = (int) ($body['eventId'] ?? 0);
    $usePreparationBoost = (bool) ($body['usePreparationBoost'] ?? false);
    Response::json(GameEngine::applyToEvent($pdo, (int) $player['id'], $eventId, $usePreparationBoost));
});

$router->post('/api/club/consumables/buy', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    Response::json(GameEngine::buyConsumable($pdo, (int) $player['id'], (string) ($body['itemKey'] ?? '')));
});

$router->post('/api/club/consumables/eilauftrag', function () use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    Response::json(GameEngine::useEilauftrag($pdo, (int) $player['id']));
});

$router->post('/api/club/banner/buy', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    Response::json(GameEngine::buyClubBanner($pdo, (int) $player['id'], (string) ($body['bannerKey'] ?? '')));
});

$router->post('/api/club/banner/select', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $bannerKey = isset($body['bannerKey']) ? (string) $body['bannerKey'] : null;
    Response::json(GameEngine::setClubBanner($pdo, (int) $player['id'], $bannerKey));
});

$router->post('/api/club/accent-color', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $color = isset($body['color']) ? (string) $body['color'] : null;
    Response::json(GameEngine::setClubAccentColor($pdo, (int) $player['id'], $color));
});

$router->post('/api/solo-lauf/apply', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $soloEventId = (int) ($body['soloEventId'] ?? 0);
    Response::json(GameEngine::applyToSoloLauf($pdo, (int) $player['id'], $soloEventId));
});

$router->post('/api/club/chat/send', function (array $body) use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $text = (string) ($body['body'] ?? '');
    Response::json(GameEngine::sendClubChatMessage($pdo, (int) $player['id'], $text));
});

$router->get('/api/club/chat/messages', function () use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    $afterId = (int) ($_GET['afterId'] ?? 0);
    Response::json(GameEngine::listClubChatMessages($pdo, (int) $player['id'], $afterId));
});

$router->get('/api/berichte', function () use ($pdo, $requirePlayer) {
    $player = $requirePlayer();
    Response::json(GameEngine::berichte($pdo, (int) $player['id']));
});

// --- Admin-Panel (www/admin.html) - eigene Auth, siehe AdminAuth.php -------------------------

$router->post('/api/admin/login', function (array $body) use ($pdo) {
    $password = (string) ($body['password'] ?? '');
    Response::json(AdminAuth::login($pdo, $password));
});

$router->get('/api/admin/players', function () use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::listPlayers($pdo));
});

$router->post('/api/admin/players/update', function (array $body) use ($pdo, $requireAdmin) {
    $requireAdmin();
    $playerId = (int) ($body['playerId'] ?? 0);
    Response::json(Admin::updatePlayerResources($pdo, $playerId, $body));
});

$router->post('/api/admin/players/delete', function (array $body) use ($pdo, $requireAdmin) {
    $requireAdmin();
    $playerId = (int) ($body['playerId'] ?? 0);
    Response::json(Admin::deletePlayer($pdo, $playerId));
});

$router->get('/api/admin/clubs', function () use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::listClubs($pdo));
});

$router->post('/api/admin/clubs/update', function (array $body) use ($pdo, $requireAdmin) {
    $requireAdmin();
    $clubId = (int) ($body['clubId'] ?? 0);
    Response::json(Admin::updateClubResources($pdo, $clubId, $body));
});

$router->get('/api/admin/clubs/chat', function () use ($pdo, $requireAdmin) {
    $requireAdmin();
    $clubId = (int) ($_GET['clubId'] ?? 0);
    Response::json(Admin::listClubChatMessages($pdo, $clubId));
});

$router->get('/api/admin/equipment-catalog', function () use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::listEquipmentCatalog($pdo));
});

$router->post('/api/admin/equipment-catalog/update', function (array $body) use ($pdo, $requireAdmin) {
    $requireAdmin();
    $levelId = (int) ($body['levelId'] ?? 0);
    Response::json(Admin::updateEquipmentLevel($pdo, $levelId, $body));
});

$router->get('/api/admin/config', function () use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(['config' => GameConfig::listAll($pdo)]);
});

$router->post('/api/admin/config/update', function (array $body) use ($pdo, $requireAdmin) {
    $requireAdmin();
    $key = (string) ($body['key'] ?? '');
    $value = (float) ($body['value'] ?? 0);
    GameConfig::update($pdo, $key, $value);
    Response::json(['status' => 'ok']);
});

$router->get('/api/admin/announcements', function () use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::listAnnouncements($pdo));
});

$router->post('/api/admin/announcements/create', function (array $body) use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::createAnnouncement($pdo, (string) ($body['title'] ?? ''), (string) ($body['body'] ?? '')));
});

$router->post('/api/admin/announcements/delete', function (array $body) use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::deleteAnnouncement($pdo, (int) ($body['id'] ?? 0)));
});

$router->get('/api/admin/events', function () use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::listEvents($pdo));
});

$router->post('/api/admin/events/create', function (array $body) use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::createEvent($pdo, $body));
});

$router->post('/api/admin/events/delete', function (array $body) use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::deleteEvent($pdo, (int) ($body['id'] ?? 0)));
});

$router->get('/api/admin/solo-laeufe', function () use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::listSoloLaeufe($pdo));
});

$router->post('/api/admin/solo-laeufe/create', function (array $body) use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::createSoloLauf($pdo, $body));
});

$router->post('/api/admin/solo-laeufe/delete', function (array $body) use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::deleteSoloLauf($pdo, (int) ($body['id'] ?? 0)));
});

$router->get('/api/admin/seasons', function () use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::listSeasons($pdo));
});

$router->post('/api/admin/seasons/create', function (array $body) use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::createSeason($pdo, $body));
});

$router->post('/api/admin/seasons/delete', function (array $body) use ($pdo, $requireAdmin) {
    $requireAdmin();
    Response::json(Admin::deleteSeason($pdo, (int) ($body['id'] ?? 0)));
});

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$router->dispatch($_SERVER['REQUEST_METHOD'], $path);
