<?php
/**
 * Notifications that pop up for signed-in players until they close them. An admin, or a player with the
 * 'manage_notifications' permission, makes them on
 * notificationAdmin.php; notificationPopup.php puts a player's open ones on the page (client-ts/notifications.ts
 * shows them) and closeNotification.php records a close. The queries are in DBManager, the tables in
 * db/notifications.sql.
 *
 * Each has an expiration day, the last day it is shown (by the server's clock); an expired one stays in the admin
 * list until it is deleted. Each has a list of players: a whitelist (only they get it) or a blacklist (everyone else gets it).
 */
class Notifications
{
    const PERMISSION = 'manage_notifications'; // in player_permission
    const ADMIN_ACCESS = 5; // player.accesslevel: may do everything
    const MAX_HEADER = 200;
    const MAX_BODY = 10000;
    const MAX_SEARCH_RESULTS = 20;
    const DEFAULT_DAYS = 30; // the expiration day the admin page suggests

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    // May make and delete notifications. No, too, if it cannot be read (db/notifications.sql not run yet), so that
    // the games page, which asks for its link, still opens.
    public function canManage($playerid)
    {
        try {
            return $this->db->hasAccessLevelOrPermission($playerid, self::ADMIN_ACCESS, self::PERMISSION);
        } catch (Throwable $e) {
            Debug::error($e);
            return false;
        }
    }

    // The notifications to show the player, oldest first: [{id, header, body}]
    public function openFor($playerid)
    {
        return $this->db->getOpenNotifications($playerid, date('Y-m-d'));
    }

    // False if there is no such notification for this player
    public function close($notificationId, $playerid)
    {
        return $this->db->closeNotification($notificationId, $playerid);
    }

    /**
     * Makes a notification from what the admin typed; $playerIds are the players on the list, $expiresOn is Y-m-d.
     * Returns a list of what is wrong with it: empty = made.
     */
    public function create($adminId, $header, $body, $listType, array $playerIds, $expiresOn)
    {
        $header = trim($header);
        $body = trim(str_replace("\r\n", "\n", $body));
        $playerIds = array_values(array_unique(array_map('intval', $playerIds)));
        $errors = array();

        if ($header === '') $errors[] = 'Give the notification a header.';
        if (mb_strlen($header, 'UTF-8') > self::MAX_HEADER) $errors[] = 'The header can have at most ' . self::MAX_HEADER . ' characters.';
        if ($body === '') $errors[] = 'Give the notification a text.';
        if (mb_strlen($body, 'UTF-8') > self::MAX_BODY) $errors[] = 'The text can have at most ' . self::MAX_BODY . ' characters.';
        if ($listType !== 'whitelist' && $listType !== 'blacklist') $errors[] = 'Pick whitelist or blacklist.';
        if ($listType === 'whitelist' && !$playerIds) $errors[] = 'A whitelist needs at least one player: nobody would get the notification.';

        $day = DateTime::createFromFormat('!Y-m-d', $expiresOn);
        if (!$day || $day->format('Y-m-d') !== $expiresOn) $errors[] = 'Give the notification an expiration day.';
        else if (self::isExpired($expiresOn)) $errors[] = 'The expiration day is in the past.';

        if (count($this->db->getPlayersByIds($playerIds)) !== count($playerIds)) $errors[] = 'A player on the list no longer exists.';

        if (!$errors) $this->db->createNotification($header, $body, $listType, $playerIds, $expiresOn, $adminId);
        return $errors;
    }

    public static function isExpired($expiresOn)
    {
        return $expiresOn < date('Y-m-d');
    }

    public function all()
    {
        return $this->db->getAllNotifications();
    }

    public function delete($notificationId)
    {
        $this->db->deleteNotification($notificationId);
    }

    /**
     * The players whose name has the text in it, for the admin page's search: [{id, name}], best match first.
     */
    public function searchPlayers($text)
    {
        $text = trim($text);
        return $text === '' ? array() : self::playerList($this->db->searchPlayersByName($text, self::MAX_SEARCH_RESULTS));
    }

    // [{id, name}] of those of the ids that are players
    public function playersByIds(array $ids)
    {
        return self::playerList($this->db->getPlayersByIds($ids));
    }

    // Names are stored through htmlspecialchars (DBManager::registerPlayer); here they are as the player typed them
    private static function playerList(array $names)
    {
        $list = array();
        foreach ($names as $id => $name) $list[] = array('id' => (int)$id, 'name' => htmlspecialchars_decode($name, ENT_QUOTES));
        return $list;
    }
}
