/**
 * @jest-environment jsdom
 */

import { updateMatchResults, initializeUpdateMatchResults } from '../../../../src/js/features/match/update-match-results.js';

describe('features/match/update-match-results', () => {
    const originalAjaxVar = window.ajax_var;
    const originalFetch = global.fetch;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
        window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'nonce-123' };
    });

    afterEach(() => {
        window.ajax_var = originalAjaxVar;
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    test('exits early if link or form is invalid or button is busy', async () => {
        global.fetch = jest.fn();
        await updateMatchResults(null);
        await updateMatchResults({});
        await updateMatchResults({ form: null });
        expect(global.fetch).not.toHaveBeenCalled();

        const btn = document.createElement('button');
        const form = document.createElement('form');
        form.id = 'form-1';
        form.appendChild(btn);
        document.body.appendChild(form);

        btn.dataset.busy = 'true';
        await updateMatchResults(btn);
        expect(global.fetch).not.toHaveBeenCalled();
    });

    test('renders success UI with object payload (home, away, winner, sets map) and sends nonce', async () => {
        document.body.innerHTML = `
            <div id="matchAlert" style="display: none;">
                <div id="matchAlertResponse"></div>
            </div>
            <div id="splash" class="d-none"></div>
            <div class="match__body"></div>
            <input id="home_points" />
            <input id="away_points" />
            <div id="match-status-home" class="team-status"></div>
            <input id="set_1_home" />
            <input id="set_1_away" />
            <form id="matchForm">
                <input name="security" value="nonce-123" />
                <input name="test" value="123" />
                <button id="btnSubmit" type="button"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                success: true,
                data: {
                    msg: 'Match successfully saved',
                    home_points: 8,
                    away_points: 2,
                    winner: 'home',
                    sets: {
                        '1': { home: 6, away: 4 }
                    }
                }
            })
        });

        const btn = document.getElementById('btnSubmit');
        await updateMatchResults(btn);

        expect(global.fetch).toHaveBeenCalledWith(
            '/wp-admin/admin-ajax.php',
            expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_update_match')
            })
        );
        expect(global.fetch.mock.calls[0][1].body).toContain('security=nonce-123');

        expect(document.getElementById('matchAlert').classList.contains('alert--success')).toBe(true);
        expect(document.getElementById('matchAlertResponse').innerHTML).toBe('Match successfully saved');
        expect(document.getElementById('home_points').value).toBe('8');
        expect(document.getElementById('away_points').value).toBe('2');
        expect(document.getElementById('match-status-home').classList.contains('winner')).toBe(true);
        expect(document.getElementById('set_1_home').value).toBe('6');
        expect(document.getElementById('set_1_away').value).toBe('4');

        expect(btn.dataset.busy).toBe('false');
        expect(btn.disabled).toBe(false);
        expect(document.querySelector('.match__body').style.display).not.toBe('none');
    });

    test('renders success UI with array payload', async () => {
        document.body.innerHTML = `
            <div id="matchAlert">
                <div id="matchAlertResponse"></div>
            </div>
            <input id="home_points" />
            <input id="away_points" />
            <div id="match-status-away"></div>
            <input id="set_2_p1" />
            <form id="matchForm">
                <input name="security" value="nonce-123" />
                <button id="btnSubmit" type="button"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                success: true,
                data: [
                    'Array format success',
                    10,
                    5,
                    'away',
                    [[2, { p1: 7 }]]
                ]
            })
        });

        const btn = document.getElementById('btnSubmit');
        await updateMatchResults(btn);

        expect(document.getElementById('matchAlertResponse').innerHTML).toBe('Array format success');
        expect(document.getElementById('home_points').value).toBe('10');
        expect(document.getElementById('away_points').value).toBe('5');
        expect(document.getElementById('match-status-away').classList.contains('winner')).toBe(true);
        expect(document.getElementById('set_2_p1').value).toBe('7');
    });

    test('handles error response from server and silences console output', async () => {
        const spyError = jest.spyOn(console, 'error').mockImplementation(() => {});
        document.body.innerHTML = `
            <div id="matchAlert"><div id="matchAlertResponse"></div></div>
            <form id="matchForm">
                <button id="btnSubmit" type="button"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: false,
            status: 400,
            statusText: 'Bad Request',
            json: async () => ({
                success: false,
                data: { message: 'Invalid set score detected' }
            })
        });

        const btn = document.getElementById('btnSubmit');
        await updateMatchResults(btn);

        expect(document.getElementById('matchAlertResponse').textContent).toContain('Invalid set score detected');
        spyError.mockRestore();
    });

    test('initializeUpdateMatchResults handles data-action and fallback id click', async () => {
        document.body.innerHTML = `
            <form id="formA">
                <input name="security" value="nonce-123" />
                <button id="btnA" data-action="update-match-results"></button>
            </form>
            <form id="formB">
                <input name="security" value="nonce-123" />
                <button id="updateMatchResults"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: true,
            json: async () => ({ success: true, data: {} })
        });

        initializeUpdateMatchResults();

        document.getElementById('btnA').click();
        await new Promise((resolve) => setTimeout(resolve, 0));
        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch.mock.calls[0][1].body).toContain('security=nonce-123');

        document.getElementById('updateMatchResults').click();
        await new Promise((resolve) => setTimeout(resolve, 0));
        expect(global.fetch).toHaveBeenCalledTimes(2);
        expect(global.fetch.mock.calls[1][1].body).toContain('security=nonce-123');
    });
});
