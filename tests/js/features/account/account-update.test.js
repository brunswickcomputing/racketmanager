/**
 * @jest-environment jsdom
 */

import { accountUpdate, initializeAccountUpdate } from '../../../../src/js/features/account/account-update.js';

describe('features/account/account-update', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = `
            <div id="accountUpdateModule">
                <div id="userAlert" style="display: none;">
                    <div id="userAlertResponse"></div>
                </div>
                <form id="memberAccountForm">
                    <input type="text" name="first_name" value="Jane" />
                    <input type="text" name="last_name" value="Doe" />
                    <button type="button" id="memberAccountButton">Save Changes</button>
                </form>
            </div>
        `;
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'account-nonce'
        };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    test('submits account update asynchronously and displays success message and class', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                success: true,
                data: {
                    msg: 'Profile updated successfully',
                    class: 'success'
                }
            })
        });

        const btn = document.getElementById('memberAccountButton');
        await accountUpdate(null, btn);

        expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
            method: 'POST',
            body: expect.stringContaining('action=racketmanager_update_account')
        }));
        expect(global.fetch.mock.calls[0][1].body).toContain('first_name=Jane');
        expect(global.fetch.mock.calls[0][1].body).toContain('last_name=Doe');

        const alertEl = document.getElementById('userAlert');
        const alertResponseEl = document.getElementById('userAlertResponse');
        expect(alertEl.style.display).not.toBe('none');
        expect(alertEl.classList.contains('alert--success')).toBe(true);
        expect(alertResponseEl.innerHTML).toBe('Profile updated successfully');
        expect(document.getElementById('accountUpdateModule').classList.contains('is-loading')).toBe(false);
    });

    test('handles account update error and shows alert', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: false,
            statusText: 'Server Error',
            json: async () => ({
                success: false,
                data: { msg: 'Email is already taken' }
            })
        });

        const btn = document.getElementById('memberAccountButton');
        await accountUpdate(null, btn);

        const alertEl = document.getElementById('userAlert');
        const alertResponseEl = document.getElementById('userAlertResponse');
        expect(alertEl.style.display).not.toBe('none');
        expect(alertResponseEl.textContent).toContain('Email is already taken');
        expect(document.getElementById('accountUpdateModule').classList.contains('is-loading')).toBe(false);
    });

    test('handles network failure (fetch reject) and shows alert', async () => {
        global.fetch.mockRejectedValueOnce(new Error('Network disconnected'));

        const btn = document.getElementById('memberAccountButton');
        await accountUpdate(null, btn);

        const alertEl = document.getElementById('userAlert');
        const alertResponseEl = document.getElementById('userAlertResponse');
        expect(alertEl.style.display).not.toBe('none');
        expect(alertResponseEl.textContent).toContain('Network disconnected');
        expect(document.getElementById('accountUpdateModule').classList.contains('is-loading')).toBe(false);
    });

    test('delegated click on #memberAccountButton triggers accountUpdate', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                success: true,
                data: { msg: 'Saved', class: 'success' }
            })
        });

        initializeAccountUpdate();
        const btn = document.getElementById('memberAccountButton');
        btn.click();

        await new Promise(resolve => setTimeout(resolve, 10));
        expect(global.fetch).toHaveBeenCalledTimes(1);
    });
});
