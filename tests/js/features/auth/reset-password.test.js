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

    test('shows readable alert and inline reset feedback for structured server errors', async () => {
        document.body.innerHTML = `
            <form id="login">
                <input type="email" id="user_login" name="log" />
                <div id="user_loginFeedback" class="invalid-feedback"></div>
            </form>
            <div id="resetPasswordModal">
                <div id="resetAlert" style="display: none;">
                    <div id="resetAlertResponse"></div>
                </div>
                <form id="reset-password">
                    <input type="email" id="reset_user_login" name="user_login" value="" />
                    <div id="reset_user_loginFeedback" class="invalid-feedback"></div>
                    <button type="button" data-action="reset-password">Reset</button>
                </form>
            </div>
        `;
        global.fetch.mockResolvedValueOnce({
            ok: false,
            status: 500,
            statusText: 'Internal Server Error',
            json: async () => ({
                success: false,
                data: {
                    error: true,
                    msg: 'Unable to request password reset',
                    err_msgs: ['Email address not supplied'],
                    err_flds: ['reset_user_login'],
                    status: 500
                }
            })
        });

        const btn = document.querySelector('[data-action="reset-password"]');
        await submitResetPassword(btn);

        const resetAlert = document.getElementById('resetAlert');
        const resetAlertText = document.getElementById('resetAlertResponse');
        expect(resetAlert.style.display).not.toBe('none');
        expect(resetAlertText.textContent).toContain('Unable to request password reset');
        expect(resetAlertText.textContent).not.toContain('[');
        expect(resetAlertText.textContent).not.toContain('{');

        expect(document.getElementById('reset_user_login').classList.contains('is-invalid')).toBe(true);
        expect(document.getElementById('reset_user_loginFeedback').textContent).toContain('Email address not supplied');

        expect(document.getElementById('user_login').classList.contains('is-invalid')).toBe(false);
        expect(document.getElementById('user_loginFeedback').textContent).toBe('');
    });

    test('shows refresh instruction in alert for expired form errors without flagging fields', async () => {
        document.body.innerHTML = `
            <div id="resetPasswordModal">
                <div id="resetAlert" style="display: none;">
                    <div id="resetAlertResponse"></div>
                </div>
                <form id="reset-password">
                    <input type="email" id="reset_user_login" name="user_login" value="a@b.test" />
                    <div id="reset_user_loginFeedback" class="invalid-feedback"></div>
                    <button type="button" data-action="reset-password">Reset</button>
                </form>
            </div>
        `;
        global.fetch.mockResolvedValueOnce({
            ok: false,
            status: 500,
            statusText: 'Internal Server Error',
            json: async () => ({
                success: false,
                data: {
                    error: true,
                    msg: 'Unable to request password reset. Form has expired. Please refresh the page and resubmit',
                    err_msgs: ['Form has expired. Please refresh the page and resubmit'],
                    err_flds: [],
                    status: 500
                }
            })
        });

        await submitResetPassword(document.querySelector('[data-action="reset-password"]'));

        const resetAlertText = document.getElementById('resetAlertResponse');
        expect(document.getElementById('resetAlert').style.display).not.toBe('none');
        expect(resetAlertText.textContent).toContain('Form has expired');
        expect(resetAlertText.textContent).toContain('refresh the page');
        expect(resetAlertText.textContent).not.toContain('[');
        expect(document.querySelectorAll('.is-invalid').length).toBe(0);
        expect(document.getElementById('reset_user_loginFeedback').textContent).toBe('');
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
