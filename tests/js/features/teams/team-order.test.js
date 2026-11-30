/**
 * @jest-environment jsdom
 */

import { showTeamOrderPlayers, validateTeamOrder, initializeTeamOrder } from '../../../../src/js/features/teams/team-order.js';

describe('features/teams/team-order', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'test-nonce-team'
        };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    describe('showTeamOrderPlayers', () => {
        test('does nothing if clubId or eventId is missing', async () => {
            document.body.innerHTML = `
                <select id="club_id"><option value="">Select Club</option></select>
                <select id="event_id"><option value="5">Event 5</option></select>
                <div id="team-order-rubbers"></div>
            `;

            await showTeamOrderPlayers();
            expect(global.fetch).not.toHaveBeenCalled();
        });

        test('loads team order rubbers when both club and event are selected', async () => {
            document.body.innerHTML = `
                <select id="club_id"><option value="12" selected>Club 12</option></select>
                <select id="event_id"><option value="5" selected>Event 5</option></select>
                <div id="team-order-details"></div>
                <div id="team-order-rubbers" style="display: none;"></div>
                <div id="teamOrderAlert"><div id="teamOrderAlertResponse"></div></div>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: false,
                status: 500,
                statusText: 'Internal Error',
                json: async () => ({ status: 500, statusText: 'Internal Error' }),
            });

            await showTeamOrderPlayers();

            expect(global.fetch).toHaveBeenCalledWith(
                '/wp-admin/admin-ajax.php',
                expect.objectContaining({
                    method: 'POST',
                    body: expect.stringContaining('action=racketmanager_show_team_order_players')
                })
            );
            const bodyStr = global.fetch.mock.calls[0][1].body;
            expect(bodyStr).toContain('clubId=12');
            expect(bodyStr).toContain('eventId=5');
            expect(bodyStr).toContain('security=test-nonce-team');

            expect(document.getElementById('teamOrderAlert').style.display).not.toBe('none');
        });
    });

    describe('validateTeamOrder', () => {
        test('returns early if link or form is invalid', async () => {
            await validateTeamOrder(null);
            await validateTeamOrder({});
            expect(global.fetch).not.toHaveBeenCalled();
        });

        test('serializes form, calls fetch and renders rubbers with success alert', async () => {
            document.body.innerHTML = `
                <div id="team-order-details"></div>
                <div id="team-order-rubbers"></div>
                <div id="teamOrderAlert"><div id="teamOrderAlertResponse"></div></div>
                <input id="match-status-1" />
                <input id="wtn_1" />
                <form id="teamOrderForm">
                    <input name="test" value="1" />
                    <button id="valBtn" type="button"></button>
                </form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    data: {
                        valid: true,
                        msg: 'Team order is valid',
                        rubbers: {
                            '1': {
                                status: 'Valid Order',
                                status_class: 'order-valid',
                                wtn: '12.5'
                            }
                        }
                    }
                })
            });

            const btn = document.getElementById('valBtn');
            await validateTeamOrder(btn, '1');

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_validate_team_order')
            }));

            expect(document.getElementById('match-status-1').value).toBe('Valid Order');
            expect(document.getElementById('match-status-1').className).toContain('order-valid');
            expect(document.getElementById('wtn_1').value).toBe('12.5');
            expect(document.getElementById('teamOrderAlertResponse').textContent).toBe('Team order is valid');
            expect(document.getElementById('teamOrderAlert').className).toContain('alert--success');
        });
    });

    describe('initializeTeamOrder', () => {
        test('attaches event listeners to club/event select and buttons', async () => {
            document.body.innerHTML = `
                <select id="club_id"><option value="1" selected>Club 1</option></select>
                <select id="event_id"><option value="2" selected>Event 2</option></select>
                <div id="team-order-details"></div>
                <div id="team-order-rubbers"></div>
                <form id="teamForm">
                    <button id="validateTeamButton" type="button"></button>
                </form>
            `;

            global.fetch.mockResolvedValue({
                ok: true,
                text: async () => '<div>rubbers</div>',
                json: async () => ({ data: { valid: true, msg: 'ok' } }),
            });

            initializeTeamOrder();

            // Trigger change on select
            const clubSelect = document.getElementById('club_id');
            clubSelect.dispatchEvent(new Event('change', { bubbles: true }));

            expect(global.fetch).toHaveBeenCalledWith(
                '/wp-admin/admin-ajax.php',
                expect.objectContaining({
                    body: expect.stringContaining('action=racketmanager_show_team_order_players'),
                })
            );

            // Trigger click on validate button
            document.getElementById('validateTeamButton').click();
            expect(global.fetch).toHaveBeenCalledWith(
                '/wp-admin/admin-ajax.php',
                expect.objectContaining({
                    body: expect.stringContaining('action=racketmanager_validate_team_order'),
                })
            );
        });
    });
});
