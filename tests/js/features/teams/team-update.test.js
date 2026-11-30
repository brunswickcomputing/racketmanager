/**
 * @jest-environment jsdom
 */

import { updateTeam, initializeTeamUpdate } from '../../../../src/js/features/teams/team-update.js';

describe('features/teams/team-update', () => {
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
        await updateTeam(null);
        await updateTeam({});
        expect(global.fetch).not.toHaveBeenCalled();
    });

    test('serializes form, calls AJAX, and updates captain details on success', async () => {
        document.body.innerHTML = `
            <div id="teamUpdateSubmit-1-2"></div>
            <div id="teamUpdateResponse-1-2" style="display: none;"></div>
            <div id="teamUpdateResponseText-1-2"></div>
            <input id="captain-1-2" value="Jane Doe" />
            <span id="captain-name-1-2"></span>
            <input id="contactno-1-2" value="07999888777" />
            <span id="captain-contact-no-1-2"></span>
            <input id="contactemail-1-2" value="jane@test.com" />
            <span id="captain-contact-email-1-2"></span>

            <form id="teamForm">
                <input id="event_id" name="event_id" value="1" />
                <input id="team_id" name="team_id" value="2" />
                <button id="updateBtn" type="button"></button>
            </form>
        `;

        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                success: true,
                data: 'Team updated successfully'
            })
        });

        const btn = document.getElementById('updateBtn');
        await updateTeam(btn);

        expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
            method: 'POST',
            body: expect.stringContaining('action=racketmanager_update_team')
        }));
        const bodyStr = global.fetch.mock.calls[0][1].body;
        expect(bodyStr).toContain('event_id=1');
        expect(bodyStr).toContain('team_id=2');

        expect(document.getElementById('captain-name-1-2').textContent).toBe('Jane Doe');
        expect(document.getElementById('captain-contact-no-1-2').textContent).toBe('07999888777');
        expect(document.getElementById('captain-contact-email-1-2').textContent).toBe('jane@test.com');
        expect(document.getElementById('teamUpdateResponse-1-2').className).toContain('alert--success');
        expect(document.getElementById('teamUpdateResponseText-1-2').textContent).toBe('Team updated successfully');
        expect(document.getElementById('teamUpdateResponse-1-2').style.display).not.toBe('none');
    });

    test('handles AJAX error callback', async () => {
        document.body.innerHTML = `
            <div id="teamUpdateSubmit-1-2"></div>
            <div id="teamUpdateResponse-1-2" style="display: none;"></div>
            <div id="teamUpdateResponseText-1-2"></div>
            <form id="teamForm">
                <input id="event_id" value="1" />
                <input id="team_id" value="2" />
                <button id="updateBtn" type="button"></button>
            </form>
        `;

        global.fetch.mockResolvedValueOnce({
            ok: false,
            status: 400,
            json: async () => ({
                success: false,
                data: { message: 'Failed to update' }
            })
        });

        const btn = document.getElementById('updateBtn');
        await updateTeam(btn);

        expect(document.getElementById('teamUpdateResponseText-1-2').textContent).toContain('Failed to update');
        expect(document.getElementById('teamUpdateResponse-1-2').style.display).not.toBe('none');
    });

    test('initializeTeamUpdate delegates click on [data-action="update-team"]', async () => {
        document.body.innerHTML = `
            <form id="myForm">
                <input id="event_id" value="1" />
                <input id="team_id" value="2" />
                <button id="clickBtn" data-action="update-team"></button>
            </form>
        `;

        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({ success: true })
        });

        initializeTeamUpdate();
        document.getElementById('clickBtn').click();

        expect(global.fetch).toHaveBeenCalled();
    });
});
