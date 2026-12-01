/**
 * @jest-environment jsdom
 */

import { submitResetPassword, initializeResetPassword } from '../../../../src/js/features/auth/reset-password.js';

describe('features/auth/reset-password', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = `
            <div id="loginAlert" style="display: none;">
                <div id="loginAlertResponse"></div>
            </div>
            <div id="resetPasswordModal">
                <div id="resetAlert" style="display: none;">
                    <div id="resetAlertResponse"></div>
                </div>
                <form id="reset-password">
                    <input type="text" name="user_login" value="player@example.com" />
                    <button type="button" data-action="reset-password">Reset</button>
                </form>
            </div>
        `;
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'reset-nonce'
        };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    test('submits form via fetch and displays success alert while closing modal', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                success: true,
                data: ['Password reset email sent']
            })
        });

        const btn = document.querySelector('[data-action="reset-password"]');
        await submitResetPassword(btn);

        expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
            method: 'POST',
            body: expect.stringContaining('action=racketmanager_reset_password')
        }));
        expect(global.fetch.mock.calls[0][1].body).toContain('user_login=player%40example.com');

        const loginAlert = document.getElementById('loginAlert');
        const loginAlertText = document.getElementById('loginAlertResponse');
        expect(loginAlert.style.display).not.toBe('none');
        expect(loginAlert.classList.contains('alert--success')).toBe(true);
        expect(loginAlertText.innerHTML).toBe('Password reset email sent');
    });

    test('displays error alert on reset password failure', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: false,
            statusText: 'Bad Request',
            json: async () => ({
                success: false,
                data: { msg: 'User does not exist' }
            })
        });

        const btn = document.querySelector('[data-action="reset-password"]');
        await submitResetPassword(btn);

        const resetAlert = document.getElementById('resetAlert');
        const resetAlertText = document.getElementById('resetAlertResponse');
        expect(resetAlert.style.display).not.toBe('none');
        expect(resetAlertText.textContent).toContain('User does not exist');
    });

    test('displays error alert on network failure', async () => {
        global.fetch.mockRejectedValueOnce(new Error('Network error'));

        const btn = document.querySelector('[data-action="reset-password"]');
        await submitResetPassword(btn);

        const resetAlert = document.getElementById('resetAlert');
        const resetAlertText = document.getElementById('resetAlertResponse');
        expect(resetAlert.style.display).not.toBe('none');
        expect(resetAlertText.textContent).toContain('Network error');
    });

    test('delegated click triggers reset password', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                success: true,
                data: ['OK']
            })
        });

        initializeResetPassword();
        const btn = document.querySelector('[data-action="reset-password"]');
        btn.click();

        await new Promise(resolve => setTimeout(resolve, 10));
        expect(global.fetch).toHaveBeenCalledTimes(1);
    });
});
