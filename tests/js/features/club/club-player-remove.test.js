/**
 * @jest-environment jsdom
 */

import { clubPlayerRemove, initializeClubPlayerRemove } from '../../../../src/js/features/club/club-player-remove.js';

describe('features/club/club-player-remove', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
        window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'nonce-rm' };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    describe('clubPlayerRemove', () => {
        test('returns early if form selector matches no elements', async () => {
            await clubPlayerRemove('#nonExistentForm', 'M');
            expect(global.fetch).not.toHaveBeenCalled();
        });

        test('submits fetch request, updates alerts and removes checked player rows on success', async () => {
            document.body.innerHTML = `
                <div id="playerDelMResponse" style="display: none;"></div>
                <div id="playerDelMResponseText"></div>
                <form id="playerDelMForm">
                    <input type="checkbox" class="checkbox" name="player[]" value="101" checked />
                    <input type="checkbox" class="checkbox" name="player[]" value="102" />
                    <input type="checkbox" class="checkbox" name="player[]" value="103" checked />
                </form>
                <div id="club_player-101">Player 101</div>
                <div id="club_player-102">Player 102</div>
                <div id="club_player-103">Player 103</div>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    data: {
                        status: 'success',
                        msg: 'Players removed successfully'
                    }
                })
            });

            await clubPlayerRemove('#playerDelMForm', 'M');

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_club_players_remove')
            }));

            const alertField = document.getElementById('playerDelMResponse');
            const alertText = document.getElementById('playerDelMResponseText');

            expect(alertField.className).toContain('alert--success');
            expect(alertText.textContent).toBe('Players removed successfully');
            expect(alertField.style.display).not.toBe('none');

            // 101 and 103 should be removed, 102 should remain
            expect(document.getElementById('club_player-101')).toBeNull();
            expect(document.getElementById('club_player-102')).not.toBeNull();
            expect(document.getElementById('club_player-103')).toBeNull();
        });

        test('handles string response message', async () => {
            document.body.innerHTML = `
                <div id="playerDelFResponse" style="display: none;"></div>
                <div id="playerDelFResponseText"></div>
                <form id="playerDelFForm"></form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    data: 'All selected players removed'
                })
            });

            await clubPlayerRemove('#playerDelFForm', 'F');

            expect(document.getElementById('playerDelFResponseText').textContent).toBe('All selected players removed');
            expect(document.getElementById('playerDelFResponse').className).toContain('alert--success');
        });

        test('handles fetch error response', async () => {
            document.body.innerHTML = `
                <div id="playerDelMResponse" style="display: none;"></div>
                <div id="playerDelMResponseText"></div>
                <form id="playerDelMForm"></form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: false,
                status: 500,
                statusText: 'Server Error',
                json: async () => ({ data: { message: 'Failed to remove players' } })
            });

            await clubPlayerRemove('#playerDelMForm', 'M');

            expect(document.getElementById('playerDelMResponseText').textContent).toContain('Failed to remove players');
            expect(document.getElementById('playerDelMResponse').style.display).not.toBe('none');
        });
    });

    describe('initializeClubPlayerRemove', () => {
        test('triggers removal with data-form-id when clicked', async () => {
            document.body.innerHTML = `
                <form id="playerDelMForm"></form>
                <button type="button"
                    data-action="club-player-remove"
                    data-form-id="playerDelMForm"
                    data-gender="M">Remove Players</button>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({ data: 'ok' })
            });

            initializeClubPlayerRemove();
            const btn = document.querySelector('[data-action="club-player-remove"]');
            btn.click();

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_club_players_remove')
            }));
        });

        test('infers form selector from this.form.id when data-form-id is omitted', async () => {
            document.body.innerHTML = `
                <form id="inferredForm">
                    <button type="button" id="clubPlayerRemoveSubmit" data-gender="F">Remove</button>
                </form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({ data: 'ok' })
            });

            initializeClubPlayerRemove();
            const btn = document.getElementById('clubPlayerRemoveSubmit');
            btn.click();

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_club_players_remove')
            }));
        });

        test('returns early if button has onclick attribute', () => {
            document.body.innerHTML = `
                <button type="button"
                    data-action="club-player-remove"
                    data-form-id="playerDelMForm"
                    data-gender="M"
                    onclick="return false;">Remove</button>
            `;

            initializeClubPlayerRemove();
            const btn = document.querySelector('[data-action="club-player-remove"]');
            btn.click();

            expect(global.fetch).not.toHaveBeenCalled();
        });

        test('returns early if form selector cannot be resolved', () => {
            document.body.innerHTML = `
                <button type="button"
                    data-action="club-player-remove"
                    data-gender="M">Remove</button>
            `;

            initializeClubPlayerRemove();
            const btn = document.querySelector('[data-action="club-player-remove"]');
            btn.click();

            expect(global.fetch).not.toHaveBeenCalled();
        });

        test('returns early if gender is missing', () => {
            document.body.innerHTML = `
                <button type="button"
                    data-action="club-player-remove"
                    data-form-id="playerDelMForm">Remove</button>
            `;

            initializeClubPlayerRemove();
            const btn = document.querySelector('[data-action="club-player-remove"]');
            btn.click();

            expect(global.fetch).not.toHaveBeenCalled();
        });
    });
});
