import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { startPlayerPicker, type PickedPlayer } from '../../source/public/client-ts/playerPicker';

const ann = { id: 1, name: 'Ann' };
const anna = { id: 2, name: 'Anna <b>' };

describe('startPlayerPicker', () => {
    let form: HTMLFormElement;
    const answers: Record<string, () => Promise<Response>> = {};
    const fetchMock = vi.fn((url: string) => answers[url]!());
    const answer = (players: PickedPlayer[]) => new Response(JSON.stringify({ players }));

    const input = () => form.querySelector<HTMLInputElement>('input[type=search]')!;
    const buttons = (list: string) => [...form.querySelectorAll<HTMLButtonElement>(`.fv-picker-${list} button`)];
    const names = (list: string) => buttons(list).map((button) => button.textContent);
    const submitted = () => new FormData(form).getAll('players[]');
    const status = () => form.querySelector('.fv-picker-status')!.textContent;
    const type = async (text: string) => {
        input().value = text;
        input().dispatchEvent(new Event('input'));
        await vi.advanceTimersByTimeAsync(200);
    };

    beforeEach(() => {
        vi.useFakeTimers();
        vi.stubGlobal('fetch', fetchMock);
        fetchMock.mockClear();
        for (const url of Object.keys(answers)) delete answers[url];
        answers['playerSearch.php?q=an'] = async () => answer([ann, anna]);
        document.body.innerHTML = '<form><div></div></form>';
        form = document.querySelector('form')!;
    });
    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });
    const start = (initial: PickedPlayer[] = []) => startPlayerPicker(form.querySelector('div')!, initial);

    it('searches, adds and removes players', async () => {
        start();
        await type(' an ');
        expect(names('results')).toEqual(['Ann', 'Anna <b>']);
        expect(submitted()).toEqual([]);

        buttons('results')[1]!.click();
        expect(names('results')).toEqual(['Ann']);
        expect(names('selected')).toEqual(['Anna <b> ×']);
        expect(submitted()).toEqual(['2']);

        buttons('selected')[0]!.click();
        expect(names('results')).toEqual(['Ann', 'Anna <b>']);
        expect(submitted()).toEqual([]);
    });

    it('starts with the players of a refused form', () => {
        start([ann]);
        expect(submitted()).toEqual(['1']);
    });

    it('searches once per pause in the typing, and not for nothing', async () => {
        start();
        input().value = 'a';
        input().dispatchEvent(new Event('input'));
        await type('an');
        expect(fetchMock.mock.calls).toEqual([['playerSearch.php?q=an']]);
        await type('');
        expect(names('results')).toEqual([]);
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('ignores an answer that comes after a newer search\'s', async () => {
        let late!: (response: Response) => void;
        answers['playerSearch.php?q=a'] = () => new Promise((resolve) => { late = resolve; });
        start();
        await type('a');
        await type('an');
        late(answer([{ id: 3, name: 'Late' }]));
        await vi.advanceTimersByTimeAsync(0);
        expect(names('results')).toEqual(['Ann', 'Anna <b>']);
    });

    it('says when nobody is found and when the search fails', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        answers['playerSearch.php?q=zz'] = async () => answer([]);
        answers['playerSearch.php?q=x%26y'] = async () => new Response('{}', { status: 500 });
        start();
        await type('zz');
        expect(status()).toBe('No player found.');
        await type('x&y');
        expect(status()).toBe('The search failed. Please try again.');
        await type('an');
        expect(status()).toBe('Click a player to add them to the list.');
        await type('');
        expect(status()).toBe('');
    });

    it('does not submit the form on Enter in the search', () => {
        start();
        expect(input().dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', cancelable: true }))).toBe(false);
    });
});
