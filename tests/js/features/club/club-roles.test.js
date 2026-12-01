/**
 * @jest-environment jsdom
 */

import { openClubRoleModal, setClubRole, initializeClubAdmin, initUserAutocomplete } from '../../../../src/js/features/club/club-roles.js';

describe('features/club/club-roles', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'club-nonce-123'
        };
        originalFetch = global.fetch;
        global.fetch = jest.fn();

        window.bootstrap = {
            Modal: {
                getOrCreateInstance: jest.fn(() => ({
                    show: jest.fn(),
                    hide: jest.fn(),
                })),
                getInstance: jest.fn(() => ({
                    show: jest.fn(),
                    hide: jest.fn(),
                })),
            }
        };
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    describe('openClubRoleModal', () => {
        test('returns early if clubRoleId is falsy', async () => {
            await openClubRoleModal(null, null);
            await openClubRoleModal(null, '');
            await openClubRoleModal(null, 0);
            expect(global.fetch).not.toHaveBeenCalled();
        });

        test('handles event without preventDefault or null event', async () => {
            global.fetch.mockResolvedValueOnce({
                ok: true,
                text: async () => '<div>Modal content</div>',
            });
            await openClubRoleModal({}, 'role-1');
            expect(global.fetch).toHaveBeenCalled();
        });

        test('handles modal exceptions in try/catch gracefully', async () => {
            document.body.innerHTML = `
                <div id="rolesResponse"><div id="rolesResponseText"></div></div>
                <div id="clubRoleModal"></div>
                <div id="splashBlockModal"></div>
            `;

            const consoleErrorSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
            window.bootstrap.Modal.getOrCreateInstance.mockImplementation(() => {
                throw new Error('Modal error');
            });

            global.fetch.mockResolvedValueOnce({
                ok: true,
                text: async () => '<div>Modal content</div>',
            });

            await openClubRoleModal(null, 'role-1');
            expect(consoleErrorSpy).toHaveBeenCalled();
            consoleErrorSpy.mockRestore();
        });

        test('loads modal UI, opens modal, and initializes user autocomplete', async () => {
            document.body.innerHTML = `
                <div id="rolesResponse"><div id="rolesResponseText"></div></div>
                <div id="clubRoleModal"></div>
                <div id="splashBlockModal"></div>
            `;

            const modalHtml = `
                <div class="modal-dialog">
                    <input id="userName" />
                </div>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                text: async () => modalHtml,
            });

            const fakeEvt = { preventDefault: jest.fn() };
            await openClubRoleModal(fakeEvt, 'role-5');

            expect(fakeEvt.preventDefault).toHaveBeenCalled();
            expect(global.fetch).toHaveBeenCalledWith(
                '/wp-admin/admin-ajax.php',
                expect.objectContaining({
                    method: 'POST',
                    body: expect.stringContaining('action=racketmanager_club_role_modal'),
                })
            );
            const bodyStr = global.fetch.mock.calls[0][1].body;
            expect(bodyStr).toContain('clubRoleId=role-5');
            expect(bodyStr).toContain('security=club-nonce-123');

            const userInput = document.getElementById('userName');
            expect(userInput).not.toBeNull();
            expect(userInput.getAttribute('role')).toBe('combobox');
            const capturedAutocompleteOpts = userInput._autocompleteLegacyOptions;
            expect(capturedAutocompleteOpts).toBeDefined();
            expect(capturedAutocompleteOpts.minLength).toBe(2);
        });

        test('handles error callback with valid JSON lacking message', async () => {
            document.body.innerHTML = `
                <div id="rolesResponse"><div id="rolesResponseText"></div></div>
                <div id="clubRoleModal"></div>
                <div id="splashBlockModal"></div>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: false,
                status: 400,
                statusText: 'Bad Request',
                text: async () => '{}',
            });

            await openClubRoleModal(null, 'role-5');

            expect(document.getElementById('rolesResponseText').textContent).toBe('An error occurred');
            expect(document.getElementById('rolesResponse').style.display).not.toBe('none');
        });

        test('handles error callback with non-JSON response falling back to handleAjaxError', async () => {
            document.body.innerHTML = `
                <div id="rolesResponse"><div id="rolesResponseText"></div></div>
                <div id="clubRoleModal"></div>
                <div id="splashBlockModal"></div>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: false,
                status: 500,
                statusText: 'Server Error',
                text: async () => '<html>Server error</html>',
            });

            await openClubRoleModal(null, 'role-5');

            expect(document.getElementById('rolesResponseText').textContent).toBe('Server Error');
            expect(document.getElementById('rolesResponse').style.display).not.toBe('none');
            expect(document.getElementById('rolesResponse').className).toContain('alert--danger');
        });
    });

    describe('setClubRole', () => {
        test('exits early if link or form or form.id is invalid', async () => {
            await setClubRole(null);
            await setClubRole({});
            await setClubRole({ form: null });
            expect(global.fetch).not.toHaveBeenCalled();
        });

        test('serializes form, calls fetch, and updates alert message on success', async () => {
            document.body.innerHTML = `
                <div id="clubRoleResponse"><div id="clubRoleResponseText"></div></div>
                <form id="roleForm">
                    <input name="role" value="captain" />
                    <button id="saveBtn" type="button"></button>
                </form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    data: {
                        status: 'warning',
                        msg: 'Role saved with warnings',
                    }
                })
            });

            const btn = document.getElementById('saveBtn');
            await setClubRole(btn);

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_set_club_role')
            }));

            expect(document.getElementById('clubRoleResponse').className).toContain('alert--warning');
            expect(document.getElementById('clubRoleResponseText').textContent).toBe('Role saved with warnings');
        });

        test('handles success response with missing data or missing properties (defaults)', async () => {
            document.body.innerHTML = `
                <div id="clubRoleResponse"><div id="clubRoleResponseText"></div></div>
                <form id="roleForm">
                    <button id="saveBtn" type="button"></button>
                </form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({})
            });

            const btn = document.getElementById('saveBtn');
            await setClubRole(btn);

            expect(document.getElementById('clubRoleResponse').className).toContain('alert--success');
            expect(document.getElementById('clubRoleResponseText').textContent).toBe('');
        });

        test('handles fetch error callback using handleAjaxError', async () => {
            document.body.innerHTML = `
                <div id="clubRoleResponse" style="display: none;"><div id="clubRoleResponseText"></div></div>
                <form id="roleForm">
                    <button id="saveBtn" type="button"></button>
                </form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: false,
                status: 500,
                statusText: 'Internal Error',
                json: async () => ({ data: { message: 'Database save failed' } })
            });

            const btn = document.getElementById('saveBtn');
            await setClubRole(btn);

            expect(document.getElementById('clubRoleResponse').style.display).not.toBe('none');
            expect(document.getElementById('clubRoleResponseText').textContent).toBe('Database save failed');
            expect(document.getElementById('clubRoleResponse').className).toContain('alert--danger');
        });
    });

    describe('user autocomplete lifecycle (source, select, change)', () => {
        test('exercises autocomplete source, select, and change handlers', async () => {
            document.body.innerHTML = `
                <input id="clubId" value="44" />
                <div id="clubRoleModal"></div>
                <div id="splashBlockModal"></div>
            `;

            const modalHtml = `
                <input id="userName" />
                <input id="userId" />
                <input id="contactno" />
                <input id="contactemail" />
                <div id="userFeedback"></div>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                text: async () => modalHtml,
            });

            await openClubRoleModal(null, 'role-1');

            const capturedOpts = document.getElementById('userName')._autocompleteLegacyOptions;
            expect(capturedOpts).toBeDefined();

            // 1. Test source callback
            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: JSON.stringify([{ value: 'John Smith', playerId: '10' }])
                })
            });

            const responseSpy = jest.fn();
            await capturedOpts.source({ term: 'John' }, responseSpy);

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_get_player_details'),
            }));
            const bodyStr = global.fetch.mock.calls[1][1].body;
            expect(bodyStr).toContain('name=John');
            expect(bodyStr).toContain('club=44');
            expect(responseSpy).toHaveBeenCalledWith([
                { value: 'John Smith', playerId: '10' }
            ]);

            // 2. Test select callback with null ui or item
            capturedOpts.select({}, null);
            capturedOpts.select({}, {});

            // 3. Test select callback when ui.item.value is string 'null'
            capturedOpts.select({}, {
                item: {
                    value: 'null',
                    playerId: '12',
                    contactno: '07123456789',
                    user_email: 'john@example.com'
                }
            });
            expect(document.getElementById('userName').value).toBe('');
            expect(document.getElementById('userId').value).toBe('12');
            expect(document.getElementById('contactno').value).toBe('07123456789');
            expect(document.getElementById('contactemail').value).toBe('john@example.com');

            // 4. Test select callback with valid player details
            capturedOpts.select({}, {
                item: {
                    value: 'Alice Wonder',
                    playerId: '15',
                    contactno: '07987654321',
                    user_email: 'alice@example.com'
                }
            });
            expect(document.getElementById('userName').value).toBe('Alice Wonder');
            expect(document.getElementById('userId').value).toBe('15');
            expect(document.getElementById('contactno').value).toBe('07987654321');
            expect(document.getElementById('contactemail').value).toBe('alice@example.com');

            // 5. Test select callback with empty/missing properties (fallback branches)
            capturedOpts.select({}, {
                item: {
                    value: undefined,
                    playerId: undefined,
                    contactno: undefined,
                    user_email: undefined
                }
            });
            expect(document.getElementById('userName').value).toBe('');
            expect(document.getElementById('userId').value).toBe('');
            expect(document.getElementById('contactno').value).toBe('');
            expect(document.getElementById('contactemail').value).toBe('');

            // 6. Test change callback (calls setPlayerDetails)
            capturedOpts.change({}, { item: null });
            expect(document.getElementById('userName').value).toBe('');
            expect(document.getElementById('userId').value).toBe('');
        });
    });

    describe('initializeClubAdmin', () => {
        test('attaches click listeners to open role modal and submit updates', () => {
            document.body.innerHTML = `
                <button class="club-role" data-club-role-id="100"></button>
                <button id="roleLink2" class="club-role" data-club-role-id="200"></button>
                <form id="clubRoleForm">
                    <button id="clubRoleUpdateSubmit"></button>
                    <button id="setClubRoleAction" data-action="set-club-role"></button>
                </form>
            `;

            global.fetch.mockResolvedValue({
                ok: true,
                text: async () => '<div>modal</div>',
                json: async () => ({ data: { msg: 'ok' } }),
            });

            initializeClubAdmin();

            // Click with data-club-role-id
            document.querySelector('.club-role').click();
            expect(global.fetch).toHaveBeenCalledWith(
                '/wp-admin/admin-ajax.php',
                expect.objectContaining({
                    body: expect.stringContaining('clubRoleId=100'),
                })
            );

            // Click second role button
            document.getElementById('roleLink2').click();
            expect(global.fetch).toHaveBeenCalledWith(
                '/wp-admin/admin-ajax.php',
                expect.objectContaining({
                    body: expect.stringContaining('clubRoleId=200'),
                })
            );

            // Click #clubRoleUpdateSubmit
            document.getElementById('clubRoleUpdateSubmit').click();
            expect(global.fetch).toHaveBeenCalledWith(
                '/wp-admin/admin-ajax.php',
                expect.objectContaining({
                    body: expect.stringContaining('action=racketmanager_set_club_role'),
                })
            );

            // Click data-action="set-club-role"
            document.getElementById('setClubRoleAction').click();
            expect(global.fetch).toHaveBeenCalledTimes(4);
        });
    });

    describe('initUserAutocomplete', () => {
        test('returns early if target #userName is absent', () => {
            document.body.innerHTML = '<div>No user name input</div>';
            expect(() => initUserAutocomplete()).not.toThrow();
        });

        test('binds safeAutocomplete to #userName and sets up source, select, and change', async () => {
            document.body.innerHTML = `
                <input id="clubId" value="77" />
                <input id="userName" />
                <input id="userId" />
                <input id="contactno" />
                <input id="contactemail" />
                <div id="userFeedback"></div>
            `;

            initUserAutocomplete();

            const userInput = document.getElementById('userName');
            const opts = userInput._autocompleteLegacyOptions;
            expect(opts).toBeDefined();
            expect(opts.minLength).toBe(2);

            // Test lookup via source
            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: [{ value: 'Test Player', playerId: '55' }]
                })
            });

            const responseCallback = jest.fn();
            await opts.source({ term: 'Test' }, responseCallback);

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_get_player_details'),
            }));
            expect(responseCallback).toHaveBeenCalledWith([{ value: 'Test Player', playerId: '55' }]);

            // Test select callback populates fields
            opts.select({}, {
                item: {
                    value: 'Test Player',
                    playerId: '55',
                    contactno: '0111222333',
                    user_email: 'test@example.com'
                }
            });

            expect(document.getElementById('userName').value).toBe('Test Player');
            expect(document.getElementById('userId').value).toBe('55');
            expect(document.getElementById('contactno').value).toBe('0111222333');
            expect(document.getElementById('contactemail').value).toBe('test@example.com');

            // Test change callback clears fields on clear
            opts.change({}, { item: null });

            expect(document.getElementById('userName').value).toBe('');
            expect(document.getElementById('userId').value).toBe('');
            expect(document.getElementById('contactno').value).toBe('');
            expect(document.getElementById('contactemail').value).toBe('');
        });

        test('maps typing, option click selection, and blur clearing through native autocomplete integration', async () => {
            document.body.innerHTML = `
                <input id="clubId" value="77" />
                <div id="clubRoleModal">
                    <input id="userName" />
                    <input id="userId" />
                    <input id="contactno" />
                    <input id="contactemail" />
                    <div id="userFeedback"></div>
                </div>
            `;

            initUserAutocomplete(document.getElementById('clubRoleModal'));

            // 1. types into #userName and sends fetch with club=77
            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: [{
                        value: 'Sarah Connor',
                        playerId: '77',
                        contactno: '07123987654',
                        user_email: 'sarah@example.com'
                    }]
                })
            });

            const userInput = document.getElementById('userName');
            userInput.value = 'Sarah';
            userInput.dispatchEvent(new Event('input'));
            await new Promise((resolve) => setTimeout(resolve, 0));

            // Check fetch body includes club=77
            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_get_player_details')
            }));
            const lastCallBody = global.fetch.mock.calls[global.fetch.mock.calls.length - 1][1].body;
            expect(lastCallBody).toContain('club=77');
            expect(lastCallBody).toContain('name=Sarah');

            // Check menu rendered and click option
            const menu = document.getElementById('userName-dropdown');
            expect(menu).not.toBeNull();
            expect(menu.classList.contains('show')).toBe(true);
            expect(menu.children).toHaveLength(1);

            menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));

            // Check all 4 fields are populated
            expect(document.getElementById('userName').value).toBe('Sarah Connor');
            expect(document.getElementById('userId').value).toBe('77');
            expect(document.getElementById('contactno').value).toBe('07123987654');
            expect(document.getElementById('contactemail').value).toBe('sarah@example.com');
            expect(menu.classList.contains('show')).toBe(false);

            // Blur with unmatched text clears the 4 fields
            userInput.dispatchEvent(new Event('focus'));
            userInput.value = 'Unmatched Name';
            userInput.dispatchEvent(new Event('blur'));

            expect(document.getElementById('userName').value).toBe('');
            expect(document.getElementById('userId').value).toBe('');
            expect(document.getElementById('contactno').value).toBe('');
            expect(document.getElementById('contactemail').value).toBe('');
        });
    });
});
