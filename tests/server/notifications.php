<?php
/**
 * Pop-up notifications (source/server/lib/Notifications.php) against the database: who gets one, closing, creating,
 * who may manage them. Needs db/notifications.sql run on the DB. Makes its own players and notifications and
 * deletes them again. Run in the PHP container, in the served copy (its varconfig.php is the Docker one):
 *
 *     docker compose exec -w /usr/src/fieryvoid php php tests/server/notifications.php
 *
 * Prints each check and exits 1 on a failure.
 */
$root = dirname(__DIR__, 2);
require_once $root . '/source/autoload.php';
require $root . '/source/server/varconfig.php';

$failed = 0;
function check($what, $ok) {
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    if (!$ok) $failed++;
}

$host = $database_host ?? 'mariadb';
$raw = mysqli_connect($host, $database_user, $database_password, $database_name, 3306);
$db = new DBManager($host, 3306, $database_name, $database_user, $database_password);
$notifications = new Notifications($db);

$prefix = 'nt' . bin2hex(random_bytes(4));
$ids = array();
$addPlayer = function ($name, $access = 1) use ($raw, &$ids) {
    mysqli_query($raw, "INSERT INTO player (username, password, accesslevel) VALUES ('" . mysqli_real_escape_string($raw, $name) . "', '!', $access)");
    return $ids[] = (int)mysqli_insert_id($raw);
};

try {
    $A = $addPlayer("{$prefix}a", 5);
    $B = $addPlayer("{$prefix}b");
    $C = $addPlayer(htmlspecialchars("{$prefix}c & o'c")); // as registerPlayer stores it

    $seen = function ($player) use ($notifications, $prefix) {
        $headers = array();
        foreach ($notifications->openFor($player) as $n) {
            if (strpos($n['header'], $prefix) === 0) $headers[$n['id']] = substr($n['header'], strlen($prefix));
        }
        return $headers;
    };
    $make = function ($what, $type, $players) use ($notifications, $prefix, $A) {
        return $notifications->create($A, $prefix . $what, "line 1\r\nline 2 🎉", $type, $players, date('Y-m-d'));
    };

    check('a whitelist is made', $make('white', 'whitelist', array($B, $B)) === array());
    check('a blacklist is made', $make('black', 'blacklist', array($C)) === array());
    check('an empty blacklist is made', $make('all', 'blacklist', array()) === array());

    check('on no list: the blacklist ones', array_values($seen($A)) === array('black', 'all'));
    check('on the whitelist: that too, oldest first', array_values($seen($B)) === array('white', 'black', 'all'));
    check('on the blacklist: not that one', array_values($seen($C)) === array('all'));
    $open = $notifications->openFor($B);
    check('the text keeps its lines and emoji', end($open)['body'] === "line 1\nline 2 🎉");

    $id = array_flip($seen($B));
    check('closing', $notifications->close($id['black'], $B) === true);
    check('closed: not shown again', array_values($seen($B)) === array('white', 'all'));
    check('closed for that player only', in_array('black', $seen($A), true));
    check('closing twice is fine', $notifications->close($id['black'], $B) === true);
    check('refuses closing one the player does not get (whitelist)', $notifications->close($id['white'], $A) === false);
    check('refuses closing one the player does not get (blacklist)', $notifications->close($id['black'], $C) === false);
    check('refuses closing one that does not exist', $notifications->close(2147483647, $A) === false);

    $day = date('Y-m-d');
    foreach (array(
        'no header' => array(' ', 'text', 'blacklist', array(), $day),
        'a long header' => array(str_repeat('ä', 201), 'text', 'blacklist', array(), $day),
        'no text' => array($prefix . 'bad', " \n", 'blacklist', array(), $day),
        'another list type' => array($prefix . 'bad', 'text', 'greylist', array(), $day),
        'an empty whitelist' => array($prefix . 'bad', 'text', 'whitelist', array(), $day),
        'an unknown player' => array($prefix . 'bad', 'text', 'whitelist', array($A, 2147483647), $day),
        'no expiration day' => array($prefix . 'bad', 'text', 'blacklist', array(), ''),
        'a day that does not exist' => array($prefix . 'bad', 'text', 'blacklist', array(), '2099-02-30'),
        'an expiration day in the past' => array($prefix . 'bad', 'text', 'blacklist', array(), date('Y-m-d', strtotime('-1 day'))),
    ) as $what => $given) {
        check('refuses ' . $what, count($notifications->create($A, ...$given)) === 1);
    }
    check('nothing refused was stored', array_values($seen($A)) === array('black', 'all'));

    $row = null;
    foreach ($notifications->all() as $n) if ((int)$n->id === $id['black']) $row = $n;
    check('the admin list: type, players and closes', $row && $row->list_type === 'blacklist' && count($row->players) === 1 && (int)$row->closed === 1);

    // made with today as the expiration day, so all of the above were on their last day
    mysqli_query($raw, "UPDATE notification SET expires_on = '" . date('Y-m-d', strtotime('-1 day')) . "' WHERE id = {$id['white']}");
    check('expired: shown to nobody', array_values($seen($B)) === array('all'));
    $listed = array_filter($notifications->all(), function ($n) use ($id) { return (int)$n->id === $id['white']; });
    check('expired: still in the admin list', count($listed) === 1 && Notifications::isExpired(reset($listed)->expires_on));

    $notifications->delete($id['black']);
    check('deleted: gone for everyone', array_values($seen($A)) === array('all'));
    $left = mysqli_fetch_row(mysqli_query($raw, "SELECT (SELECT COUNT(*) FROM notification_player WHERE notification_id = {$id['black']}) + (SELECT COUNT(*) FROM notification_closed WHERE notification_id = {$id['black']})"));
    check('deleted: its list and closes too', (int)$left[0] === 0);

    $names = function ($text) use ($notifications) { return array_column($notifications->searchPlayers($text), 'name', 'id'); };
    check('search: by part of the name, whatever the case', $names(strtoupper(substr($prefix, 2)) . 'B') === array($B => "{$prefix}b"));
    check('search: the names as typed, not as stored', $names("{$prefix}c & o'") === array($C => "{$prefix}c & o'c"));
    $long = $addPlayer("0{$prefix}a");
    check('search: the exact name first, then the rest', array_keys($names("{$prefix}a")) === array($A, $long));
    check('search: % and _ are only characters', $names("{$prefix}%") === array() && $names("{$prefix}_") === array());
    check('search: a quote and a backslash do no harm', $names("{$prefix}'\\") === array());
    check('search: nothing typed, nothing found', $names(' ') === array());
    mysqli_query($raw, "UPDATE player SET is_cpu = 1 WHERE id = $long");
    check('search: no CPU players', array_keys($names("{$prefix}a")) === array($A));
    for ($i = 0; $i < 25; $i++) $addPlayer("{$prefix}many$i");
    check('search: a limited number', count($names("{$prefix}many")) === Notifications::MAX_SEARCH_RESULTS);
    check('players by id', $notifications->playersByIds(array($C, 2147483647)) === array(array('id' => $C, 'name' => "{$prefix}c & o'c")));

    check('access level 5 may manage', $notifications->canManage($A) === true);
    check('a plain player may not', $notifications->canManage($B) === false);
    mysqli_query($raw, "INSERT INTO player_permission (player_id, permission, granted_by) VALUES ($B, 'make_variants', $A)");
    check('nor with another permission', $notifications->canManage($B) === false);
    mysqli_query($raw, "INSERT INTO player_permission (player_id, permission, granted_by) VALUES ($B, 'manage_notifications', $A)");
    check('with manage_notifications, may', $notifications->canManage($B) === true);
} finally {
    $list = implode(',', $ids ?: array(0));
    mysqli_query($raw, "DELETE FROM notification WHERE created_by IN ($list)");
    mysqli_query($raw, "DELETE FROM player_permission WHERE player_id IN ($list)");
    mysqli_query($raw, "DELETE FROM player WHERE id IN ($list)");
}

echo $failed ? "$failed failed\n" : "all passed\n";
exit($failed ? 1 : 0);
