<?php
// Admin page: make and delete the notifications that pop up for signed-in players (Notifications.php).
require_once 'global.php';

if (empty($_SESSION["user"])) {
    header('Location: index.php');
    exit;
}
$userid = (int)$_SESSION["user"];
$notifications = Manager::notifications();
if (!$notifications->canManage($userid)) {
    http_response_code(403);
    echo 'You do not have permission to manage notifications.';
    exit;
}
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

// Another site cannot make an admin's browser post these forms: it does not know the token
if (empty($_SESSION['notificationToken'])) $_SESSION['notificationToken'] = bin2hex(random_bytes(16));
$token = $_SESSION['notificationToken'];

$field = function ($name) {
    return isset($_POST[$name]) && is_string($_POST[$name]) ? $_POST[$name] : '';
};
$playerIds = isset($_POST['players']) && is_array($_POST['players']) ? array_filter($_POST['players'], 'is_string') : array();
$errors = array();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($token, $field('token'))) {
        $errors[] = 'This page was out of date. Please try again.';
    } else if ($field('action') === 'delete') {
        $notifications->delete((int)$field('id'));
    } else {
        $errors = $notifications->create($userid, $field('header'), $field('body'), $field('listType'), $playerIds, $field('expiresOn'));
    }
    if (!$errors) {
        // so that a reload does not post again
        $_SESSION['notificationNotice'] = $field('action') === 'delete' ? 'Notification deleted.' : 'Notification created.';
        header('Location: notificationAdmin.php', true, 303);
        exit;
    }
}
$notice = $_SESSION['notificationNotice'] ?? '';
unset($_SESSION['notificationNotice']);

$html = function ($text) { return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'); };
$selected = $playerIds ? $notifications->playersByIds($playerIds) : array(); // a refused form keeps its players
// player names are stored through htmlspecialchars already (DBManager::registerPlayer)
$nameHtml = function ($name) { return htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8', false); };
$expiresOn = $field('expiresOn') !== '' ? $field('expiresOn') : date('Y-m-d', strtotime('+' . Notifications::DEFAULT_DAYS . ' days'));
$listType = $field('listType') === 'whitelist' ? 'whitelist' : 'blacklist';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fiery Void - Notifications</title>
    <!-- Shared fv design tokens (roadmap item 6): MUST load before every other stylesheet. -->
    <link href="<?php echo AssetLoader::getAssetUrl('styles/tokens.css'); ?>" rel="stylesheet" type="text/css">
    <link href="<?php echo AssetLoader::getAssetUrl('styles/base.css'); ?>" rel="stylesheet" type="text/css">
    <link href="<?php echo AssetLoader::getAssetUrl('styles/gamesNew.css'); ?>" rel="stylesheet" type="text/css">
    <link href="<?php echo AssetLoader::getAssetUrl('styles/notifications.css'); ?>" rel="stylesheet" type="text/css">
    <!-- The player search (client-ts/playerPicker.ts) -->
    <script>window.fvSelectedPlayers = <?php echo json_encode($selected, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;</script>
    <script type="module" src="<?php echo AssetLoader::getAssetUrl('client-ts/dist/notifications.js'); ?>"></script>
</head>
<body class="fv-notif-admin">
<main>
    <a href="games.php">&larr; Games</a>
    <h1>Pop-up notifications</h1>
    <p>A notification pops up for signed-in players until they close it or it expires.</p>

<?php if ($notice !== ''): ?>
    <p class="fv-notif-ok" role="status"><?php echo $html($notice); ?></p>
<?php endif; ?>
<?php if ($errors): ?>
    <ul class="fv-notif-errors" role="alert">
<?php foreach ($errors as $error): ?>
        <li><?php echo $html($error); ?></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>

    <form method="post" class="fv-notif-box">
        <h2>New notification</h2>
        <input type="hidden" name="token" value="<?php echo $html($token); ?>">
        <label>Header
            <input type="text" name="header" required maxlength="<?php echo Notifications::MAX_HEADER; ?>" value="<?php echo $html($field('header')); ?>">
        </label>
        <label>Text
            <textarea name="body" required rows="6" maxlength="<?php echo Notifications::MAX_BODY; ?>"><?php echo $html($field('body')); ?></textarea>
        </label>
        <fieldset>
            <legend>Who gets it</legend>
            <label><input type="radio" name="listType" value="blacklist"<?php echo $listType === 'blacklist' ? ' checked' : ''; ?>> Blacklist: everyone except the players below (none = everyone)</label>
            <label><input type="radio" name="listType" value="whitelist"<?php echo $listType === 'whitelist' ? ' checked' : ''; ?>> Whitelist: only the players below</label>
        </fieldset>
        <div id="fvPlayerPicker" class="fv-picker"></div>
        <label>Expires after (the last day it is shown)
            <input type="date" name="expiresOn" required min="<?php echo date('Y-m-d'); ?>" value="<?php echo $html($expiresOn); ?>">
        </label>
        <button type="submit" name="action" value="create" class="btn btn-primary">Create notification</button>
    </form>

    <h2>Existing notifications</h2>
<?php $all = $notifications->all(); ?>
<?php if (!$all): ?>
    <p>None yet.</p>
<?php endif; ?>
<?php foreach ($all as $row): ?>
<?php $expired = Notifications::isExpired($row->expires_on); ?>
    <article class="fv-notif-box<?php echo $expired ? ' fv-notif-expired' : ''; ?>">
        <h3><?php echo $html($row->header); ?></h3>
        <p class="fv-notif-body"><?php echo $html($row->body); ?></p>
        <p class="fv-notif-meta">
            <?php echo $html($row->created_at); ?> &middot;
<?php if (!$row->players): ?>
            <?php echo $row->list_type === 'whitelist' ? 'Nobody' : 'Everyone'; ?>
<?php else: ?>
            <?php echo $row->list_type === 'whitelist' ? 'Only' : 'Everyone except'; ?>: <?php echo implode(', ', array_map($nameHtml, $row->players)); ?>
<?php endif; ?>
            &middot; <?php echo $expired ? '<strong>expired</strong>, last shown' : 'shown until'; ?> <?php echo $html($row->expires_on); ?>
            &middot; closed by <?php echo (int)$row->closed; ?>
        </p>
        <form method="post" onsubmit="return confirm('Delete this notification for everyone?');">
            <input type="hidden" name="token" value="<?php echo $html($token); ?>">
            <input type="hidden" name="id" value="<?php echo (int)$row->id; ?>">
            <button type="submit" name="action" value="delete" class="btn">Delete</button>
        </form>
    </article>
<?php endforeach; ?>
</main>
</body>
</html>
