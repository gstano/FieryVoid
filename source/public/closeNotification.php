<?php
// The signed-in player closed a notification (client-ts/notifications.ts): POST { id } as JSON. It is not shown to
// them again.
require_once 'global.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$playerid = $_SESSION['user'] ?? null;
session_write_close();

$reply = function ($status, $body) {
    http_response_code($status);
    echo json_encode($body);
    exit;
};

if (!$playerid) $reply(401, array('error' => 'Not logged in.'));
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $reply(405, array('error' => 'POST { id }.'));

$input = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($input) || !isset($input['id']) || !is_int($input['id'])) $reply(400, array('error' => 'A notification id is needed.'));

if (!Manager::notifications()->close($input['id'], (int)$playerid)) $reply(404, array('error' => 'No such notification for you.'));
$reply(200, array('id' => $input['id']));
