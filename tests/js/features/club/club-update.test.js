/**
 * @jest-environment jsdom
 */

import { updateClub, initializeClubUpdate } from '../../../../src/js/features/club/club-update.js';

describe('features/club/club-update', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
        window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'nonce-1' };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    test('exits early if link or form is invalid', async () => {
        const spyError = jest.spyOn(console, 'error').mockImplementation(() => {});

        const result1 = await updateClub(null, null);
        const result2 = await updateClub(null, {});
        expect(result1).toBe(false);
        expect(result2).toBe(false);
        expect(global.fetch).not.toHaveBeenCalled();

        spyError.mockRestore();
    });

    test('serializes form, calls fetch, and updates status alert', async () => {
        document.body.innerHTML = `
            <button id="updateClubSubmit"></button>
            <div id="clubUpdateResponse" style="display: none;"></div>
            <div id="clubUpdateResponseText"></div>
            <form id="clubForm">
                <input name="club_name" value="Leigh LTC" />
                <button id="submitBtn" type="button"></button>
            </form>
        `;

        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                data: {
                    status: 'success',
                    msg: 'Club updated'
                }
            })
        });

        const btn = document.getElementById('submitBtn');
        const fakeEvt = { preventDefault: jest.fn() };
        await updateClub(fakeEvt, btn);

        expect(fakeEvt.preventDefault).toHaveBeenCalled();
        expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
            method: 'POST',
            body: expect.stringContaining('action=racketmanager_update_club')
        }));

        expect(document.getElementById('clubUpdateResponse').className).toContain('alert--success');
        expect(document.getElementById('clubUpdateResponseText').textContent).toBe('Club updated');
        expect(document.getElementById('clubUpdateResponse').style.display).not.toBe('none');
    });

    test('handles fetch error callback', async () => {
        document.body.innerHTML = `
            <button id="updateClubSubmit"></button>
            <div id="clubUpdateResponse" style="display: none;"></div>
            <div id="clubUpdateResponseText"></div>
            <form id="clubForm">
                <button id="submitBtn" type="button"></button>
            </form>
        `;

        global.fetch.mockResolvedValueOnce({
            ok: false,
            status: 500,
            statusText: 'Server Error',
            json: async () => ({ data: { message: 'Failed to update club' } })
        });

        const btn = document.getElementById('submitBtn');
        await updateClub(null, btn);

        expect(document.getElementById('clubUpdateResponseText').textContent).toContain('Failed to update club');
        expect(document.getElementById('clubUpdateResponse').style.display).not.toBe('none');
    });

    test('initializeClubUpdate binds click on #updateClubSubmit', async () => {
        document.body.innerHTML = `
            <form id="myClubForm">
                <button id="updateClubSubmit"></button>
            </form>
        `;

        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({ data: { msg: 'ok' } })
        });

        initializeClubUpdate();
        document.getElementById('updateClubSubmit').click();

        expect(global.fetch).toHaveBeenCalled();
    });
});
