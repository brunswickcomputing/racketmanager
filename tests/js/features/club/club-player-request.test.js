/**
 * @jest-environment jsdom
 */

import { clubPlayerRequest, initializeClubPlayerRequest } from '../../../../src/js/features/club/club-player-request.js';

describe('features/club/club-player-request', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
        window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'nonce-req' };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    describe('clubPlayerRequest', () => {
        test('returns early if form element is absent', async () => {
            await clubPlayerRequest();
            expect(global.fetch).not.toHaveBeenCalled();
        });

        test('submits fetch request, updates alert on success object response', async () => {
            document.body.innerHTML = `
                <div id="playerAddResponse" style="display: none;"></div>
                <div id="playerAddResponseText"></div>
                <form id="playerRequestFrm">
                    <input name="player_name" value="Jane Doe" />
                </form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    data: {
                        status: 'success',
                        msg: 'Player request submitted'
                    }
                })
            });

            await clubPlayerRequest();

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_club_player_request')
            }));

            const alertField = document.getElementById('playerAddResponse');
            const alertText = document.getElementById('playerAddResponseText');

            expect(alertField.className).toContain('alert--success');
            expect(alertText.textContent).toBe('Player request submitted');
            expect(alertField.style.display).not.toBe('none');
        });

        test('handles string response message', async () => {
            document.body.innerHTML = `
                <div id="playerAddResponse" style="display: none;"></div>
                <div id="playerAddResponseText"></div>
                <form id="playerRequestFrm"></form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    data: 'Request processed'
                })
            });

            await clubPlayerRequest();

            expect(document.getElementById('playerAddResponseText').textContent).toBe('Request processed');
            expect(document.getElementById('playerAddResponse').className).toContain('alert--success');
        });

        test('handles fetch error response', async () => {
            document.body.innerHTML = `
                <div id="playerAddResponse" style="display: none;"></div>
                <div id="playerAddResponseText"></div>
                <form id="playerRequestFrm"></form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: false,
                status: 500,
                statusText: 'Server Error',
                json: async () => ({ data: { message: 'Failed to request player' } })
            });

            await clubPlayerRequest();

            expect(document.getElementById('playerAddResponseText').textContent).toContain('Failed to request player');
            expect(document.getElementById('playerAddResponse').style.display).not.toBe('none');
        });
    });

    describe('initializeClubPlayerRequest', () => {
        test('attaches click listener to submit player request', async () => {
            document.body.innerHTML = `
                <form id="playerRequestFrm"></form>
                <button type="button" id="clubPlayerUpdateSubmit" data-action="club-player-request">Request</button>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({ data: 'ok' })
            });

            initializeClubPlayerRequest();
            const btn = document.getElementById('clubPlayerUpdateSubmit');
            btn.click();

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_club_player_request')
            }));
        });

        test('ignores click if button has onclick attribute', () => {
            document.body.innerHTML = `
                <form id="playerRequestFrm"></form>
                <button type="button" id="clubPlayerUpdateSubmit" onclick="return false;">Request</button>
            `;

            initializeClubPlayerRequest();
            const btn = document.getElementById('clubPlayerUpdateSubmit');
            btn.click();

            expect(global.fetch).not.toHaveBeenCalled();
        });
    });
});
