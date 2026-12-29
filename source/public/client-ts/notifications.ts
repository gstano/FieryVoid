// The notifications an admin has made for this player (notificationAdmin.php), one at a time over the page. Closing
// one tells the server (closeNotification.php), so it is not shown again; leaving the page without closing does not.

export interface PlayerNotification {
    id: number;
    header: string;
    body: string;
}

declare global {
    interface Window {
        fvNotifications?: PlayerNotification[]; // printed by notificationPopup.php
    }
}

export function showNotifications(notifications: PlayerNotification[]): void {
    const [current, ...rest] = notifications;
    if (!current) return;

    const focusedBefore = document.activeElement;

    const header = document.createElement('h2');
    header.id = 'fvNotificationHeader';
    header.textContent = current.header;

    const body = document.createElement('p');
    body.className = 'fv-notif-body';
    body.textContent = current.body;

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'fv-notif-close';
    button.textContent = 'Close';

    const box = document.createElement('div');
    box.className = 'fv-notif-popup';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    box.setAttribute('aria-labelledby', header.id);
    box.append(header, body, button);

    const overlay = document.createElement('div');
    overlay.className = 'fv-notif-overlay';
    overlay.append(box);

    const close = () => {
        window.removeEventListener('keydown', onKey, true);
        window.removeEventListener('keyup', stopKey, true);
        overlay.remove();
        if (focusedBefore instanceof HTMLElement) focusedBefore.focus();
        saveClosed(current.id);
        showNotifications(rest);
    };

    // The popup owns the keyboard, so that no key reaches the map's hotkeys. Its one control is the button:
    // Tab stays on it, Enter and Space press it (the browser's own behaviour) and Escape closes too.
    const stopKey = (event: KeyboardEvent) => event.stopPropagation();
    const onKey = (event: KeyboardEvent) => {
        event.stopPropagation();
        if (event.key === 'Tab') {
            event.preventDefault();
            button.focus();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            close();
        }
    };
    window.addEventListener('keydown', onKey, true);
    window.addEventListener('keyup', stopKey, true);
    button.addEventListener('click', close);

    document.body.append(overlay);
    button.focus();
}

function saveClosed(id: number): void {
    // keepalive: it is sent even if the player leaves the page at once. If it fails, the notification
    // only shows again on the next page.
    fetch('closeNotification.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id }),
        keepalive: true
    }).then((response) => {
        if (!response.ok) console.error(`Closing notification ${id} failed: ${response.status}`);
    }).catch((error: unknown) => console.error(`Closing notification ${id} failed`, error));
}
