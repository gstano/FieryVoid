<?php
// The player search of notificationAdmin.php (client-ts/playerPicker.ts): GET ?q=<part of a name> gives
// { players: [{ id, name }] }, best match first. Only for those who may manage notifications.
require_once 'global.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$playerid = $_SESSION['user'] ?? null;
session_write_close();

$notifications = Manager::notifications();
if (!$playerid || !$notifications->canManage((int)$playerid)) {
    http_response_code(403);
    echo json_encode(array('error' => 'You do not have permission to search players.'));
    exit;
}

$text = isset($_GET['q']) && is_string($_GET['q']) ? $_GET['q'] : '';
echo json_encode(array('players' => $notifications->searchPlayers($text)), JSON_INVALID_UTF8_SUBSTITUTE);
