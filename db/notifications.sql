-- Pop-up notifications for signed-in players (notificationAdmin.php makes them, notificationPopup.php shows them).
-- Run once on each server's DB. Until it is run the pages work as before, without notifications.
--
-- list_type says what notification_player's rows mean: 'whitelist' = only those players get the notification,
-- 'blacklist' = everyone but those (so a blacklist with no players = everyone).
-- expires_on: the last day it is shown; after that it stays here, for the admin page, but pops up for nobody.
-- notification_closed: who has closed it; a closed notification is not shown to that player again.
-- utf8mb4, so a text can have emoji (DBManager::withUtf8mb4).
CREATE TABLE IF NOT EXISTS `notification` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `header` varchar(200) NOT NULL,
  `body` text NOT NULL,
  `list_type` enum('whitelist','blacklist') NOT NULL,
  `expires_on` date NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `notification_player` (
  `notification_id` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  PRIMARY KEY (`notification_id`, `player_id`),
  CONSTRAINT `fk_notification_player` FOREIGN KEY (`notification_id`) REFERENCES `notification` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `notification_closed` (
  `notification_id` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `closed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`notification_id`, `player_id`),
  CONSTRAINT `fk_notification_closed` FOREIGN KEY (`notification_id`) REFERENCES `notification` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Permissions by name, apart from player.accesslevel (5 = admin, which may do everything). The same table as in
-- shipVariants.sql (the variant editor); whichever file runs first makes it. To let a player manage notifications:
--   INSERT INTO player_permission (player_id, permission, granted_by) VALUES (<player id>, 'manage_notifications', <your id>);
CREATE TABLE IF NOT EXISTS `player_permission` (
  `player_id`  int(11)     NOT NULL,
  `permission` varchar(32) NOT NULL,
  `granted_by` int(11)     NOT NULL,
  `granted_at` datetime    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`player_id`, `permission`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
