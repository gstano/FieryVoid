// Picks players by searching the database (playerSearch.php): type part of a name, click a match to add it, click an
// added player to take it off. The added players go with the surrounding form as players[] = id.

export interface PickedPlayer {
    id: number;
    name: string;
}

declare global {
    interface Window {
        fvSelectedPlayers?: PickedPlayer[]; // printed by notificationAdmin.php
    }
}

const SEARCH_DELAY_MS = 200; // after the last key

export function startPlayerPicker(root: HTMLElement, initial: PickedPlayer[]): void {
    let selected = [...initial];
    let found: PickedPlayer[] = [];
    let latestSearch = 0; // answers can come out of order: only the latest search's is shown
    let timer: ReturnType<typeof setTimeout> | undefined;

    const label = document.createElement('label');
    const input = document.createElement('input');
    input.type = 'search';
    input.autocomplete = 'off';
    input.placeholder = 'Search by name';
    label.append('Players', input);

    const status = document.createElement('p');
    status.className = 'fv-picker-status';
    status.setAttribute('role', 'status');

    const results = document.createElement('ul');
    results.className = 'fv-picker-results';
    results.setAttribute('aria-label', 'Players found');

    const chosen = document.createElement('ul');
    chosen.className = 'fv-picker-selected';
    chosen.setAttribute('aria-label', 'Players on the list');

    root.replaceChildren(chosen, label, status, results);

    const available = () => found.filter((player) => !selected.some((other) => other.id === player.id));

    const item = (player: PickedPlayer, text: string, action: string, onClick: () => void) => {
        const li = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = text;
        button.setAttribute('aria-label', `${action} ${player.name}`);
        button.addEventListener('click', onClick);
        li.append(button);
        return li;
    };

    const draw = () => {
        chosen.replaceChildren(...selected.map((player) => {
            const li = item(player, `${player.name} ×`, 'Remove', () => {
                selected = selected.filter((other) => other.id !== player.id);
                draw();
                input.focus();
            });
            const field = document.createElement('input');
            field.type = 'hidden';
            field.name = 'players[]';
            field.value = String(player.id);
            li.append(field);
            return li;
        }));
        results.replaceChildren(...available().map((player) => item(player, player.name, 'Add', () => add(player))));
    };

    const add = (player: PickedPlayer) => {
        selected.push(player);
        draw();
        input.focus();
        input.select(); // ready for the next name
    };

    const search = async () => {
        const text = input.value.trim();
        const current = ++latestSearch;
        let players: PickedPlayer[] = [];
        let message = '';
        if (text) {
            try {
                const response = await fetch(`playerSearch.php?q=${encodeURIComponent(text)}`);
                if (!response.ok) throw new Error(`playerSearch.php: ${response.status}`);
                players = ((await response.json()) as { players: PickedPlayer[] }).players;
                message = players.length ? 'Click a player to add them to the list.' : 'No player found.';
            } catch (error) {
                console.error('Player search failed', error);
                message = 'The search failed. Please try again.';
            }
        }
        if (current !== latestSearch) return;
        found = players;
        status.textContent = message;
        draw();
    };

    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => void search(), SEARCH_DELAY_MS);
    });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') event.preventDefault(); // not the form's submit
    });

    draw();
}
