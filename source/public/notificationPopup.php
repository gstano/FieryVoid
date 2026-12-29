<?php
// Included at the end of a page: the signed-in player's open notifications, for client-ts/notifications.ts to pop up.
// Prints nothing when there are none. A failure here (the tables not made yet: db/notifications.sql) is logged and
// costs only the notifications, never the page.
$fvNotifications = array();
if (!empty($_SESSION["user"])) {
    try {
        $fvNotifications = Manager::notifications()->openFor((int)$_SESSION["user"]);
    } catch (Throwable $e) {
        Debug::error($e);
    }
}
if ($fvNotifications): ?>
<link href="<?php echo AssetLoader::getAssetUrl('styles/notifications.css'); ?>" rel="stylesheet" type="text/css">
<script>window.fvNotifications = <?php echo json_encode($fvNotifications, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;</script>
<script type="module" src="<?php echo AssetLoader::getAssetUrl('client-ts/dist/notifications.js'); ?>"></script>
<?php endif; ?>
