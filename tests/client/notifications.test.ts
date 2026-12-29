import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { showNotifications } from '../../source/public/client-ts/notifications';

const popups = () => [...document.querySelectorAll('.fv-notif-popup')];
const shown = () => document.querySelector('.fv-notif-popup h2')?.textContent;
const closeButton = () => document.querySelector<HTMLButtonElement>('.fv-notif-close')!;
const press = (key: string) => document.activeElement!.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }));

const first = { id: 4, header: 'First', body: 'line 1\nline 2' };
const second = { id: 7, header: 'Second', body: '<img src=x onerror=alert(1)>' };

describe('showNotifications', () => {
    const fetchMock = vi.fn(() => Promise.resolve(new Response('{}')));
    const closedIds = () => (fetchMock.mock.calls as unknown as [string, RequestInit][])
        .map(([url, init]) => [url, JSON.parse(init.body as string)]);

    beforeEach(() => {
        fetchMock.mockClear();
        vi.stubGlobal('fetch', fetchMock);
    });
    afterEach(() => {
        while (closeButton()) closeButton().click();
        vi.unstubAllGlobals();
    });

    it('shows nothing when there are none', () => {
        showNotifications([]);
        expect(popups()).toHaveLength(0);
    });

    it('shows one at a time and tells the server of each close', () => {
        showNotifications([first, second]);
        expect(popups()).toHaveLength(1);
        expect(shown()).toBe('First');
        expect(document.querySelector('.fv-notif-body')!.textContent).toBe('line 1\nline 2');
        expect(fetchMock).not.toHaveBeenCalled();

        closeButton().click();
        expect(shown()).toBe('Second');
        expect(closedIds()).toEqual([['closeNotification.php', { id: 4 }]]);

        closeButton().click();
        expect(popups()).toHaveLength(0);
        expect(closedIds()).toEqual([['closeNotification.php', { id: 4 }], ['closeNotification.php', { id: 7 }]]);
    });

    it('shows markup as text', () => {
        showNotifications([second]);
        expect(document.querySelector('.fv-notif-popup img')).toBeNull();
    });

    it('closes on Escape, and keeps keys from the page only while open', () => {
        const pageKey = vi.fn();
        document.addEventListener('keydown', pageKey);
        showNotifications([first]);
        expect(document.activeElement).toBe(closeButton());

        press('a');
        expect(popups()).toHaveLength(1);
        press('Escape');
        expect(popups()).toHaveLength(0);
        expect(closedIds()).toEqual([['closeNotification.php', { id: 4 }]]);
        expect(pageKey).not.toHaveBeenCalled();

        press('a');
        expect(pageKey).toHaveBeenCalledTimes(1);
        document.removeEventListener('keydown', pageKey);
    });
});
