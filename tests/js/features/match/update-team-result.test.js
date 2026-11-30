/**
 * @jest-environment jsdom
 */

import { updateTeamResult, initializeTeamMatchResult } from '../../../../src/js/features/match/update-team-result.js';
import * as matchHeaderModule from '../../../../src/js/features/match/match-header.js';

describe('features/match/update-team-result', () => {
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

    test('exits early if link or link.form is missing or link is busy', async () => {
        global.fetch = jest.fn();
        await updateTeamResult(null);
        await updateTeamResult({});
        await updateTeamResult({ form: null });
        expect(global.fetch).not.toHaveBeenCalled();

        // Busy guard
        const link = document.createElement('button');
        const form = document.createElement('form');
        form.id = 'test-form';
        form.appendChild(link);
        document.body.appendChild(form);

        link.dataset.busy = 'true';
        await updateTeamResult(link);
        expect(global.fetch).not.toHaveBeenCalled();
    });

    test('serializes form, passes security nonce, calls AJAX and renders rubbers, players, sets, warnings and errors', async () => {
        const spyHeader = jest.spyOn(matchHeaderModule, 'matchHeader').mockImplementation(() => {});

        document.body.innerHTML = `
            <div id="matchAlert">
                <div id="matchAlertResponse"></div>
            </div>
            <div id="splash" class="d-none"></div>
            <div id="showMatchRubbers"></div>
            <input id="current_match_id" value="456" />
            <div id="matchStatusButton"></div>

            <!-- Rubbers fields -->
            <input id="match-status-1-home" />
            <input id="homeplayer1_1" />
            <input id="players_1_home_1" />
            <input id="set_1_home_1" />

            <!-- Away winner rubber fields -->
            <input id="match-status-2-away" />
            <input id="awayplayer1_2" />
            <input id="players_2_away_1" />
            <input id="set_2_away_1" />

            <!-- Warnings and feedback -->
            <input id="warnPlayer1" />
            <div id="warnPlayer1Feedback"></div>

            <!-- Field errors and feedback -->
            <input id="errField1" />
            <div id="errField1Feedback"></div>

            <form id="rubberForm">
                <input name="security" value="nonce-123" />
                <input name="test_field" value="test_val" />
                <button id="submitBtn" type="button"></button>
            </form>
        `;

        const mockResponse = {
            success: true,
            data: {
                msg: 'Rubbers updated successfully',
                status: 'success',
                rubbers: {
                    '1': {
                        winner: 'home',
                        players: {
                            home: ['John Doe']
                        },
                        sets: {
                            home: { '1': 6 }
                        }
                    },
                    '2': {
                        winner: 'away',
                        players: {
                            away: ['Jane Smith']
                        },
                        sets: {
                            away: { '1': 6 }
                        }
                    }
                },
                warnings: {
                    warnPlayer1: 'Check player eligibility'
                },
                err_flds: ['errField1'],
                err_msgs: ['Invalid score']
            }
        };

        global.fetch = jest.fn().mockResolvedValue({
            ok: true,
            json: async () => mockResponse
        });

        const btn = document.getElementById('submitBtn');
        await updateTeamResult(btn);

        expect(global.fetch).toHaveBeenCalledWith(
            '/wp-admin/admin-ajax.php',
            expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_update_rubbers')
            })
        );
        expect(global.fetch.mock.calls[0][1].body).toContain('security=nonce-123');

        expect(document.getElementById('matchAlert').classList.contains('alert--success')).toBe(true);
        expect(document.getElementById('matchAlertResponse').innerHTML).toBe('Rubbers updated successfully');
        expect(document.getElementById('match-status-1-home').classList.contains('winner')).toBe(true);
        expect(document.getElementById('match-status-1-home').value).toBe('W');
        expect(document.getElementById('homeplayer1_1').value).toBe('John Doe');
        expect(document.getElementById('players_1_home_1').value).toBe('John Doe');
        expect(document.getElementById('set_1_home_1').value).toBe('6');

        expect(document.getElementById('match-status-2-away').classList.contains('winner')).toBe(true);
        expect(document.getElementById('match-status-2-away').value).toBe('W');
        expect(document.getElementById('awayplayer1_2').value).toBe('Jane Smith');
        expect(document.getElementById('players_2_away_1').value).toBe('Jane Smith');
        expect(document.getElementById('set_2_away_1').value).toBe('6');

        // Warnings
        expect(document.getElementById('warnPlayer1').classList.contains('is-invalid')).toBe(true);
        expect(document.getElementById('warnPlayer1Feedback').innerHTML).toBe('Check player eligibility');

        // Field errors
        expect(document.getElementById('errField1').classList.contains('is-invalid')).toBe(true);
        expect(document.getElementById('errField1Feedback').innerHTML).toBe('Invalid score');

        // Match header called
        expect(spyHeader).toHaveBeenCalledWith('456', true);

        expect(document.getElementById('matchAlert').style.display).not.toBe('none');
        expect(document.getElementById('showMatchRubbers').style.display).not.toBe('none');
        expect(btn.dataset.busy).toBe('false');
        expect(btn.disabled).toBe(false);

        spyHeader.mockRestore();
    });

    test('handles AJAX error callback and silences console output', async () => {
        const spyError = jest.spyOn(console, 'error').mockImplementation(() => {});
        document.body.innerHTML = `
            <div id="matchAlert"><div id="matchAlertResponse"></div></div>
            <form id="rubberForm">
                <input name="security" value="nonce-123" />
                <button id="submitBtn" type="button"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: false,
            status: 400,
            statusText: 'Bad Request',
            json: async () => ({
                success: false,
                data: { message: 'Server failed to update rubber' }
            })
        });

        const btn = document.getElementById('submitBtn');
        await updateTeamResult(btn);

        expect(document.getElementById('matchAlertResponse').textContent).toContain('Server failed to update rubber');
        spyError.mockRestore();
    });

    test('handles empty response data gracefully', async () => {
        const spyHeader = jest.spyOn(matchHeaderModule, 'matchHeader').mockImplementation(() => {});

        document.body.innerHTML = `
            <div id="matchAlert"><div id="matchAlertResponse"></div></div>
            <div id="splash" class="d-none"></div>
            <div id="showMatchRubbers"></div>
            <form id="rubberForm">
                <button id="submitBtn" type="button"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: true,
            json: async () => ({})
        });

        const btn = document.getElementById('submitBtn');
        await updateTeamResult(btn);

        expect(document.getElementById('matchAlert').classList.contains('alert--success')).toBe(true);
        expect(document.getElementById('matchAlertResponse').innerHTML).toBe('');
        expect(spyHeader).toHaveBeenCalled();

        spyHeader.mockRestore();
    });

    test('preserves rubber field indexes when a response contains a null rubber', async () => {
        const spyHeader = jest.spyOn(matchHeaderModule, 'matchHeader').mockImplementation(() => {});

        document.body.innerHTML = `
            <div id="matchAlert"><div id="matchAlertResponse"></div></div>
            <input id="match-status-1-away" />
            <input id="awayplayer1_1" />
            <input id="players_1_away_1" />
            <input id="set_1_1_away" />
            <input id="match-status-2-away" />
            <input id="awayplayer1_2" />
            <input id="players_2_away_1" />
            <input id="set_2_1_away" />
            <form id="rubberForm">
                <button id="submitBtn" type="button"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                data: {
                    rubbers: {
                        '1': null,
                        '2': {
                            winner: 'away',
                            players: { away: ['X'] },
                            sets: { '1': { away: 6 } }
                        }
                    }
                }
            })
        });

        await updateTeamResult(document.getElementById('submitBtn'));

        expect(document.getElementById('match-status-2-away').classList.contains('winner')).toBe(true);
        expect(document.getElementById('match-status-2-away').value).toBe('W');
        expect(document.getElementById('awayplayer1_2').value).toBe('X');
        expect(document.getElementById('players_2_away_1').value).toBe('X');
        expect(document.getElementById('set_2_1_away').value).toBe('6');

        expect(document.getElementById('match-status-1-away').classList.contains('winner')).toBe(false);
        expect(document.getElementById('match-status-1-away').value).toBe('');
        expect(document.getElementById('awayplayer1_1').value).toBe('');
        expect(document.getElementById('players_1_away_1').value).toBe('');
        expect(document.getElementById('set_1_1_away').value).toBe('');

        spyHeader.mockRestore();
    });

    test('catches error and logs to console.error if matchHeader fails', async () => {
        const headerError = new Error('Failed to refresh header');
        const spyHeader = jest.spyOn(matchHeaderModule, 'matchHeader').mockRejectedValue(headerError);
        const spyConsoleError = jest.spyOn(console, 'error').mockImplementation(() => {});

        document.body.innerHTML = `
            <div id="matchAlert"><div id="matchAlertResponse"></div></div>
            <div id="splash" class="d-none"></div>
            <div id="showMatchRubbers"></div>
            <form id="rubberForm">
                <button id="submitBtn" type="button"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                success: true,
                data: { msg: 'Updated' }
            })
        });

        const btn = document.getElementById('submitBtn');
        await updateTeamResult(btn);

        expect(spyHeader).toHaveBeenCalled();
        expect(spyConsoleError).toHaveBeenCalledWith(headerError);
        expect(btn.disabled).toBe(false);
        expect(btn.dataset.busy).toBe('false');

        spyHeader.mockRestore();
        spyConsoleError.mockRestore();
    });

    test('initializeTeamMatchResult binds click on [data-action="update-team-result"]', async () => {
        document.body.innerHTML = `
            <form id="actionForm">
                <input name="security" value="nonce-123" />
                <button id="actionBtn" data-action="update-team-result"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: true,
            json: async () => ({ success: true, data: {} })
        });

        initializeTeamMatchResult();

        const btn = document.getElementById('actionBtn');
        btn.click();

        await new Promise((resolve) => setTimeout(resolve, 0));

        expect(global.fetch).toHaveBeenCalledWith(
            expect.any(String),
            expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_update_rubbers')
            })
        );
        expect(global.fetch.mock.calls[0][1].body).toContain('security=nonce-123');
    });
});
