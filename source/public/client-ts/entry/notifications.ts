// Entry point for notifications: the ones that pop up for a signed-in player (notificationPopup.php loads it, on any
// page that includes it, only when there is something to show) and the player search of the page that makes them
// (notificationAdmin.php). Needs nothing else of the page.
import { showNotifications } from '../notifications';
import { startPlayerPicker } from '../playerPicker';

showNotifications(window.fvNotifications ?? []);

const picker = document.getElementById('fvPlayerPicker');
if (picker) startPlayerPicker(picker, window.fvSelectedPlayers ?? []);
