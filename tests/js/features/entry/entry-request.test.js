/**
 * @jest-environment jsdom
 */

import { initializeEntryRequest, entryRequest } from '../../../../src/js/features/entry/entry-request.js';

describe('features/entry/entry-request', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = `
            <div id="entry-details"></div>
            <div id="entryAlert" style="display:none;"></div>
            <div id="entryAlertResponse"></div>
            <button id="entrySubmit">Submit</button>
            <form id="form-entry">
                <input type="hidden" name="player_id" value="123" />
            </form>
        `;
        window.ajax_var = { url: '/wp-admin/admin-ajax.php' };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
        jest.clearAllMocks();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    describe('initializeEntryRequest', () => {
        test('extracts type from dataset when clicked', async () => {
            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({ success: true, data: 'Entry received' })
            });

            document.body.innerHTML += `
                <button type="button" data-action="entry-submit" data-type="tournament">Enter</button>
            `;

            initializeEntryRequest();
            const btn = document.querySelector('[data-action="entry-submit"]');
            btn.click();

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_tournament_entry'),
            }));
            const bodyStr = global.fetch.mock.calls[0][1].body;
            expect(bodyStr).toContain('player_id=123');
        });

        test('falls back to getAttribute("data-type") or jQuery.data("type") if dataset.type is absent', async () => {
            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({ success: true, data: 'Entry received' })
            });

            const btn = document.createElement('button');
            btn.setAttribute('data-action', 'entry-submit');
            btn.setAttribute('data-type', 'league');
            document.body.appendChild(btn);

            initializeEntryRequest();
            btn.click();

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_league_entry'),
            }));
        });

        test('returns early if type is missing', async () => {
            const btn = document.createElement('button');
            btn.setAttribute('data-action', 'entry-submit');
            document.body.appendChild(btn);

            initializeEntryRequest();
            btn.click();

            expect(global.fetch).not.toHaveBeenCalled();
        });

        test('handles successful entry response and updates alert', async () => {
            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: ['Entry confirmed', 'success']
                })
            });

            await entryRequest(null, 'tournament');

            expect(document.getElementById('entryAlertResponse').textContent).toBe('Entry confirmed');
            expect(document.getElementById('entryAlert').className).toContain('alert--success');
        });
    });
});
