/**
 * @jest-environment jsdom
 */

import { initializeTeamSelection, handleTeamSelectionChange } from '../../../../src/js/features/teams/team-selection.js';

describe('features/teams/team-selection', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'team-nonce-sel'
        };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    test('populates captain and team details upon select change', async () => {
        document.body.innerHTML = `
            <select class="cupteam" name="team[event10]">
                <option value="5" selected>Team 5</option>
            </select>
            <div id="splash-event10" class="d-none" style="display: none;"></div>
            <div id="team-dtls-event10"></div>
            <div id="team-event10"></div>
            <input id="captain-event10" />
            <input id="captainId-event10" />
            <input id="contactno-event10" />
            <input id="contactemail-event10" />
            <input id="matchday-event10" />
            <input id="matchtime-event10" />
        `;

        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                data: {
                    info: {
                        captain_name: 'Bob Hope',
                        captain_id: '99',
                        captain_contact_no: '07111222333',
                        captain_email: 'bob@example.com',
                        match_day_num: '3',
                        match_time: '19:00',
                    }
                }
            })
        });

        initializeTeamSelection();
        const select = document.querySelector('select.cupteam');
        await handleTeamSelectionChange({ target: select });

        expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
            method: 'POST',
            body: expect.stringContaining('action=racketmanager_get_team_info')
        }));
        const bodyStr = global.fetch.mock.calls[0][1].body;
        expect(bodyStr).toContain('teamId=5');
        expect(bodyStr).toContain('eventId=event10');

        expect(document.getElementById('captain-event10').value).toBe('Bob Hope');
        expect(document.getElementById('captainId-event10').value).toBe('99');
        expect(document.getElementById('contactno-event10').value).toBe('07111222333');
        expect(document.getElementById('contactemail-event10').value).toBe('bob@example.com');
        expect(document.getElementById('matchday-event10').value).toBe('3');
        expect(document.getElementById('matchtime-event10').value).toBe('19:00');
    });

    test('displays error message when request fails', async () => {
        document.body.innerHTML = `
            <select class="cupteam" name="team[event10]">
                <option value="5" selected>Team 5</option>
            </select>
            <div id="splash-event10" class="d-none"></div>
            <div id="team-dtls-event10"></div>
            <div id="team-event10"></div>
            <div id="team-event10Feedback"></div>
        `;

        global.fetch.mockResolvedValueOnce({
            ok: false,
            status: 404,
            statusText: 'Not Found',
            json: async () => ({ data: { msg: 'Team not found' } })
        });

        initializeTeamSelection();
        const select = document.querySelector('select.cupteam');
        await handleTeamSelectionChange({ target: select });

        expect(document.getElementById('team-event10Feedback').textContent).toBe('Team not found');
        expect(document.getElementById('team-event10').className).toContain('is-invalid');
    });

    test('ignores change on elements without select.cupteam', async () => {
        document.body.innerHTML = `
            <select name="other">
                <option value="1">Other</option>
            </select>
        `;

        initializeTeamSelection();
        const select = document.querySelector('select[name="other"]');
        await handleTeamSelectionChange({ target: select });

        expect(global.fetch).not.toHaveBeenCalled();
    });
});
