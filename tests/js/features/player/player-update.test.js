/**
 * @jest-environment jsdom
 */

import { updatePlayer, initializePlayerUpdate } from '../../../../src/js/features/player/player-update.js';
import * as ajaxErrorModule from '../../../../src/js/features/ajax/handle-ajax-error.js';

describe('features/player/player-update', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = `
            <form id="playerForm">
                <input type="text" name="player_name" value="Roger" />
                <button type="button" id="updatePlayerSubmit">Update</button>
            </form>
            <div id="playerUpdateResponse" style="display: none;">
                <span id="playerUpdateResponseText"></span>
            </div>
        `;
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'player-update-nonce'
        };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        delete window.ajax_var;
        jest.restoreAllMocks();
    });

    test('returns false and logs error when link or form is invalid', async () => {
        const consoleSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
        const res = await updatePlayer(null, null);
        expect(res).toBe(false);
        expect(consoleSpy).toHaveBeenCalledWith('updatePlayer: invalid link/form');
        expect(global.fetch).not.toHaveBeenCalled();
    });

    test('submits player form and updates UI on success', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                success: true,
                data: { state: 'success', msg: 'Player profile updated' }
            })
        });

        const btn = document.getElementById('updatePlayerSubmit');
        const res = await updatePlayer(null, btn);

        expect(res).toBe(false);
        expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
            method: 'POST',
            body: expect.stringContaining('action=racketmanager_update_player'),
        }));
        const bodyStr = global.fetch.mock.calls[0][1].body;
        expect(bodyStr).toContain('player_name=Roger');

        expect(document.getElementById('playerUpdateResponse').className).toContain('alert--success');
        expect(document.getElementById('playerUpdateResponseText').textContent).toBe('Player profile updated');
        expect(document.getElementById('playerUpdateResponse').style.display).not.toBe('none');
        expect(document.getElementById('updatePlayerSubmit').style.display).not.toBe('none');
    });

    test('handles error response by calling handleAjaxError', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: false,
            status: 400,
            json: async () => ({ success: false, data: { msg: 'Failed update' } })
        });

        const handleSpy = jest.spyOn(ajaxErrorModule, 'handleAjaxError').mockImplementation(() => {});

        const btn = document.getElementById('updatePlayerSubmit');
        await updatePlayer(null, btn);

        expect(handleSpy).toHaveBeenCalled();
        expect(document.getElementById('playerUpdateResponse').style.display).not.toBe('none');
        expect(document.getElementById('updatePlayerSubmit').style.display).not.toBe('none');
    });

    test('initializePlayerUpdate delegates click on #updatePlayerSubmit', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({ success: true, data: {} })
        });

        initializePlayerUpdate();

        document.getElementById('updatePlayerSubmit').click();
        expect(global.fetch).toHaveBeenCalled();
    });
});
