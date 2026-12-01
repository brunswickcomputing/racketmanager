/**
 * @jest-environment jsdom
 */

import { submitLogin, initializeLogin, loginNavigator } from '../../../../src/js/features/auth/login.js';

describe('features/auth/login', () => {
    let originalFetch;
    let redirectSpy;

    beforeEach(() => {
        document.body.innerHTML = `
            <div id="login">
                <div id="loginAlert" style="display: none;">
                    <div id="loginAlertResponse"></div>
                </div>
                <input type="text" id="user_login" value="testuser" />
                <input type="password" id="user_pass" value="password123" />
                <input type="hidden" id="redirect_to" value="/dashboard" />
                <button data-action="login-submit">Log In</button>
            </div>
        `;
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'login-test-nonce'
        };
        originalFetch = global.fetch;
        global.fetch = jest.fn();

        redirectSpy = jest.spyOn(loginNavigator, 'redirect').mockImplementation(() => {});
    });

    afterEach(() => {
        global.fetch = originalFetch;
        redirectSpy.mockRestore();
        jest.restoreAllMocks();
    });

    test('submits login credentials via fetch and redirects on success', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                success: true,
                data: '/dashboard'
            })
        });

        const btn = document.querySelector('[data-action="login-submit"]');
        await submitLogin(btn);

        expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body: expect.any(String)
        }));

        const body = global.fetch.mock.calls[0][1].body;
        expect(body).toContain('action=racketmanager_login');
        expect(body).toContain('security=login-test-nonce');
        expect(body).toContain('log=testuser');
        expect(body).toContain('pwd=password123');
        expect(body).toContain('redirect_to=%2Fdashboard');

        expect(redirectSpy).toHaveBeenCalledWith('/dashboard');
        expect(document.getElementById('login').style.opacity).toBe('1');
    });

    test('displays error message when login fails with error response', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: false,
            statusText: 'Unauthorized',
            json: async () => ({
                success: false,
                data: { msg: 'Invalid username or password' }
            })
        });

        await submitLogin();

        const alertEl = document.getElementById('loginAlert');
        const alertText = document.getElementById('loginAlertResponse');
        expect(alertEl.style.display).not.toBe('none');
        expect(alertText.textContent).toContain('Invalid username or password');
        expect(document.getElementById('login').style.opacity).toBe('1');
    });

    test('displays fallback statusText when response fails without json payload', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: false,
            statusText: 'Internal Server Error',
            json: async () => {
                throw new Error('Invalid JSON');
            }
        });

        await submitLogin();

        const alertEl = document.getElementById('loginAlert');
        const alertText = document.getElementById('loginAlertResponse');
        expect(alertEl.style.display).not.toBe('none');
        expect(alertText.textContent).toContain('Internal Server Error');
        expect(document.getElementById('login').style.opacity).toBe('1');
    });

    test('displays error message when fetch network request fails', async () => {
        global.fetch.mockRejectedValueOnce(new Error('Network connection failed'));

        await submitLogin();

        const alertEl = document.getElementById('loginAlert');
        const alertText = document.getElementById('loginAlertResponse');
        expect(alertEl.style.display).not.toBe('none');
        expect(alertText.textContent).toContain('Network connection failed');
        expect(document.getElementById('login').style.opacity).toBe('1');
    });

    test('delegated click initializes login submission', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                success: true,
                data: '/welcome'
            })
        });

        initializeLogin();

        const btn = document.querySelector('[data-action="login-submit"]');
        btn.click();

        // Allow microtasks to complete
        await new Promise(resolve => setTimeout(resolve, 10));

        expect(global.fetch).toHaveBeenCalledTimes(1);
    });
});
