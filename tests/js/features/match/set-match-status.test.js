/**
 * @jest-environment jsdom
 */

import { setMatchStatus, initializeSetMatchStatus } from '../../../../src/js/features/match/set-match-status.js';
import * as rubberStatusUi from '../../../../src/js/features/match/rubber-status-ui.js';
import * as modalUtils from '../../../../src/js/features/modals/modal-utils.js';

describe('features/match/set-match-status', () => {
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

    test('exits early if link or link.form is missing', async () => {
        global.fetch = jest.fn();
        await setMatchStatus(null);
        await setMatchStatus({});
        await setMatchStatus({ form: null });
        expect(global.fetch).not.toHaveBeenCalled();
    });

    test('serializes form, passes security nonce, and updates status for rubbers when num_rubbers provided', async () => {
        const spyMsg = jest.spyOn(rubberStatusUi, 'setRubberStatusMessages').mockImplementation(() => {});
        const spyClasses = jest.spyOn(rubberStatusUi, 'setRubberStatusClasses').mockImplementation(() => {});
        const spyHideModal = jest.spyOn(modalUtils, 'hideModal').mockImplementation(() => {});

        document.body.innerHTML = `
            <div id="splashBlockMatch"></div>
            <div id="matchStatusResponse"></div>
            <div id="matchStatusResponseText"></div>
            <input id="match_status" />
            <input id="match_status_1" />
            <input id="match_status_2" />
            <div id="statusModal"></div>
            <form id="statusForm">
                <input name="security" value="nonce-123" />
                <input name="test" value="abc" />
                <button id="btnStatus" type="button"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                success: true,
                data: {
                    match_status: 'completed',
                    status_message: { '1': 'Rubber 1 finished' },
                    status_class: { '1': 'winner' },
                    num_rubbers: 2,
                    modal: 'statusModal'
                }
            })
        });

        const btn = document.getElementById('btnStatus');
        await setMatchStatus(btn);

        expect(global.fetch).toHaveBeenCalledWith(
            expect.any(String),
            expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_set_fixture_status')
            })
        );
        const fetchBody = global.fetch.mock.calls[0][1].body;
        expect(fetchBody).toContain('security=nonce-123');

        expect(spyMsg).toHaveBeenCalledTimes(2);
        expect(spyClasses).toHaveBeenCalledTimes(2);
        expect(document.getElementById('match_status_1').value).toBe('completed');
        expect(document.getElementById('match_status_2').value).toBe('completed');
        expect(document.getElementById('match_status').value).toBe('completed');
        expect(spyHideModal).toHaveBeenCalledWith('#statusModal');

        expect(document.getElementById('splashBlockMatch').classList.contains('is-loading')).toBe(false);

        spyMsg.mockRestore();
        spyClasses.mockRestore();
    });

    test('handles singles / non-rubber match status updates', async () => {
        const spyTeamMsg = jest.spyOn(rubberStatusUi, 'setTeamMessage').mockImplementation(() => {});

        document.body.innerHTML = `
            <div id="splashBlockMatch"></div>
            <div id="matchStatusResponse"></div>
            <div id="matchStatusResponseText"></div>
            <input id="match_status" />
            <div id="match-status-home" class="winner"></div>
            <div id="match-status-away"></div>
            <form id="statusForm">
                <input name="security" value="nonce-123" />
                <button id="btnStatus" type="button"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                success: true,
                data: {
                    match_status: 'walkover',
                    status_message: { home: 'Walkover Win' },
                    status_class: { home: 'winner', away: 'loser' }
                }
            })
        });

        const btn = document.getElementById('btnStatus');
        await setMatchStatus(btn);

        expect(spyTeamMsg).toHaveBeenCalledWith('#match-message-home', 'Walkover Win');
        expect(document.getElementById('match-status-home').classList.contains('winner')).toBe(true);
        expect(document.getElementById('match-status-away').classList.contains('loser')).toBe(true);
        expect(document.getElementById('match_status').value).toBe('walkover');

        spyTeamMsg.mockRestore();
    });

    test('safely catches modal hide exceptions', async () => {
        const spyError = jest.spyOn(console, 'error').mockImplementation(() => {});
        jest.spyOn(modalUtils, 'hideModal').mockImplementation(() => {
            throw new Error('Modal error');
        });

        document.body.innerHTML = `
            <div id="splashBlockMatch"></div>
            <div id="matchStatusResponse"></div>
            <div id="matchStatusResponseText"></div>
            <input id="match_status" />
            <form id="statusForm">
                <button id="btnStatus" type="button"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                success: true,
                data: {
                    match_status: 'completed',
                    modal: 'brokenModal'
                }
            })
        });

        const btn = document.getElementById('btnStatus');
        await setMatchStatus(btn);

        expect(spyError).toHaveBeenCalled();
        expect(document.getElementById('match_status').value).toBe('completed');
        spyError.mockRestore();
    });

    test('handles AJAX error response and silences console output', async () => {
        const spyError = jest.spyOn(console, 'error').mockImplementation(() => {});
        document.body.innerHTML = `
            <div id="splashBlockMatch"></div>
            <div id="matchStatusResponse" style="display: none;"></div>
            <div id="matchStatusResponseText"></div>
            <form id="statusForm">
                <button id="btnStatus" type="button"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: false,
            status: 400,
            statusText: 'Bad Request',
            json: async () => ({
                success: false,
                data: { message: 'Invalid fixture status transition' }
            })
        });

        const btn = document.getElementById('btnStatus');
        await setMatchStatus(btn);

        expect(document.getElementById('matchStatusResponseText').textContent).toContain('Invalid fixture status transition');
        expect(document.getElementById('matchStatusResponse').style.display).not.toBe('none');
        spyError.mockRestore();
    });

    test('initializeSetMatchStatus attaches click handler to [data-action="set-match-status"]', async () => {
        document.body.innerHTML = `
            <form id="formAction">
                <input name="security" value="nonce-123" />
                <button id="actionBtn" data-action="set-match-status"></button>
            </form>
        `;

        global.fetch = jest.fn().mockResolvedValue({
            ok: true,
            json: async () => ({ success: true, data: {} })
        });

        initializeSetMatchStatus();
        document.getElementById('actionBtn').click();

        await new Promise((resolve) => setTimeout(resolve, 0));

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch.mock.calls[0][1].body).toContain('security=nonce-123');
    });
});
