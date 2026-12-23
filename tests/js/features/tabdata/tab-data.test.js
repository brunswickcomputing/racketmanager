/**
 * @jest-environment jsdom
 */

import { initializeTabData, tabData, tabDataLink, attachTabDataToGlobal } from '../../../../src/js/features/tabdata/tab-data.js';

describe('features/tabdata/tab-data', () => {
    const originalAjaxVar = window.ajax_var;
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
        window.history.pushState({}, '', 'http://localhost/current-page/');
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'test-nonce-123'
        };
        originalFetch = global.fetch;
        global.fetch = jest.fn().mockResolvedValue({
            ok: true,
            text: async () => '<div>Default Content</div>'
        });
    });

    afterEach(() => {
        delete window.Racketmanager;
        window.ajax_var = originalAjaxVar;
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    describe('attachTabDataToGlobal', () => {
        test('attaches tabData and tabDataLink to window.Racketmanager', () => {
            attachTabDataToGlobal();
            expect(window.Racketmanager).toBeDefined();
            expect(window.Racketmanager.tabData).toBe(tabData);
            expect(window.Racketmanager.tabDataLink).toBe(tabDataLink);
        });
    });

    describe('initializeTabData', () => {
        test('attaches click listeners to .tabData and .tabDataLink elements and passes security nonce', async () => {
            document.body.innerHTML = `
                <button class="tabData" data-type="league" data-type-id="10" data-season="2024" data-name="summer" data-competition-type="mens" data-bs-target="#overview"></button>
                <a class="tabDataLink" data-type="league" data-type-id="10" data-season="2024" data-link="/league/summer/2024/fixtures" data-link-id="fixtures-1" data-link-type="fixtures"></a>
                <div id="leagueTabContent">
                    <div id="overview" class="tab-pane active"></div>
                    <div id="fixtures" class="tab-pane"></div>
                </div>
            `;

            initializeTabData();

            const tabBtn = document.querySelector('.tabData');
            const linkBtn = document.querySelector('.tabDataLink');

            // Trigger tabData click
            tabBtn.click();
            expect(global.fetch).toHaveBeenCalledTimes(1);
            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                },
                body: expect.any(String)
            }));

            const body1 = global.fetch.mock.calls[0][1].body;
            expect(body1).toContain('action=racketmanager_get_tab_data');
            expect(body1).toContain('security=test-nonce-123');
            expect(body1).toContain('target=league');
            expect(body1).toContain('targetId=10');
            expect(body1).toContain('season=2024');
            expect(body1).toContain('name=summer');
            expect(body1).toContain('competitionType=mens');
            expect(body1).toContain('tab=overview');

            // Trigger tabDataLink click
            linkBtn.click();
            expect(global.fetch).toHaveBeenCalledTimes(2);
            const body2 = global.fetch.mock.calls[1][1].body;
            expect(body2).toContain('action=racketmanager_get_tab_data');
            expect(body2).toContain('security=test-nonce-123');
            expect(body2).toContain('target=league');
            expect(body2).toContain('targetId=10');
            expect(body2).toContain('season=2024');
            expect(body2).toContain('tab=fixtures');
            expect(body2).toContain('link_id=fixtures-1');
        });
    });

    describe('tabData', () => {
        test('logs error and returns if no target attribute found', () => {
            const spyError = jest.spyOn(console, 'error').mockImplementation(() => {});
            const button = document.createElement('button');
            const event = {
                preventDefault: jest.fn(),
                currentTarget: button
            };

            tabData(event, 'league', 1, '2024', 'summer', 'mens');

            expect(event.preventDefault).toHaveBeenCalled();
            expect(spyError).toHaveBeenCalledWith('No tab target found');
            expect(global.fetch).not.toHaveBeenCalled();
            spyError.mockRestore();
        });

        test('skips AJAX call if URL would not change', () => {
            const spyLog = jest.spyOn(console, 'log').mockImplementation(() => {});
            const button = document.createElement('button');
            button.setAttribute('data-bs-target', '#fixtures');
            const event = {
                preventDefault: jest.fn(),
                currentTarget: button
            };

            // Expected URL: http://localhost/mens/summer/2024/fixtures/
            const expectedUrl = 'http://localhost/mens/summer/2024/fixtures/';
            window.history.pushState({}, '', expectedUrl);

            tabData(event, 'league', 1, '2024', 'summer', 'mens');

            expect(event.preventDefault).toHaveBeenCalled();
            expect(spyLog).not.toHaveBeenCalled();
            expect(global.fetch).not.toHaveBeenCalled();
            spyLog.mockRestore();
        });

        test('builds URLs correctly across different types (tournament, event, competition, fallback)', async () => {
            const pushStateSpy = jest.spyOn(window.history, 'pushState');
            const cases = [
                { type: 'tournament', comp: 'singles', expected: 'http://localhost/tournament/open/results/' },
                { type: 'event', comp: 'mixed', expected: 'http://localhost/mixeds/open/2024/results/' },
                { type: 'competition', comp: 'mens', expected: 'http://localhost/open/2024/results/' },
                { type: 'other', comp: 'none', expected: 'http://localhost/other/open/results/' }
            ];

            for (const { type, comp, expected } of cases) {
                window.history.pushState({}, '', 'http://localhost/current-page/');
                document.body.innerHTML = `
                    <button id="btn-${type}" data-bs-target="#results"></button>
                    <div id="${type}TabContent">
                        <div id="results"></div>
                    </div>
                `;
                const btn = document.querySelector(`#btn-${type}`);
                const event = { preventDefault: jest.fn(), currentTarget: btn };

                global.fetch.mockResolvedValueOnce({
                    ok: true,
                    text: async () => '<div>Content for ' + type + '</div>'
                });

                await tabData(event, type, 5, '2024', 'open', comp);

                const lastCall = global.fetch.mock.calls[global.fetch.mock.calls.length - 1];
                expect(lastCall[0]).toBe('/wp-admin/admin-ajax.php');
                expect(lastCall[1].body).toContain('action=racketmanager_get_tab_data');
                expect(lastCall[1].body).toContain('security=test-nonce-123');
                expect(lastCall[1].body).toContain('target=' + type);
                expect(lastCall[1].body).toContain('tab=results');

                expect(pushStateSpy).toHaveBeenCalledWith(
                    { html: '<div>Content for ' + type + '</div>' },
                    '',
                    expected
                );
            }

            pushStateSpy.mockRestore();
        });

        test('handles successful AJAX response and updates DOM and history', async () => {
            window.history.pushState({}, '', 'http://localhost/current-page/');
            document.body.innerHTML = `
                <button id="btn" data-bs-target="#matches"></button>
                <div id="leagueTabContent">
                    <div id="matches">Old Content</div>
                </div>
            `;
            const pushStateSpy = jest.spyOn(window.history, 'pushState');
            const btn = document.querySelector('#btn');
            const event = { preventDefault: jest.fn(), currentTarget: btn };

            global.fetch.mockResolvedValueOnce({
                ok: true,
                text: async () => '<div>Loaded Matches Content</div>'
            });

            await tabData(event, 'league', 10, '2024', 'summer', 'mens');

            expect(document.querySelector('#matches').innerHTML).toBe('<div>Loaded Matches Content</div>');
            expect(pushStateSpy).toHaveBeenCalledWith(
                { html: '<div>Loaded Matches Content</div>' },
                '',
                'http://localhost/mens/summer/2024/matches/'
            );
            expect(document.querySelector('#leagueTabContent').classList.contains('is-loading')).toBe(false);

            pushStateSpy.mockRestore();
        });

        test('handles AJAX error response and displays error message in tabContent', async () => {
            const spyError = jest.spyOn(console, 'error').mockImplementation(() => {});
            window.history.pushState({}, '', 'http://localhost/current-page/');
            document.body.innerHTML = `
                <button id="btn" data-bs-target="#tab1"></button>
                <div id="leagueTabContent">
                    <div id="tab1"></div>
                </div>
            `;
            const btn = document.querySelector('#btn');
            const event = { preventDefault: jest.fn(), currentTarget: btn };

            global.fetch.mockRejectedValueOnce(new Error('Network error'));

            await tabData(event, 'league', 10, '2024', 'summer', 'mens');

            expect(spyError).toHaveBeenCalledWith('Tab data load error:', expect.any(Error));
            expect(document.querySelector('#leagueTabContent .alert-danger').textContent).toBe('Failed to load content');
            expect(document.querySelector('#leagueTabContent').classList.contains('is-loading')).toBe(false);

            spyError.mockRestore();
        });
    });

    describe('tabDataLink', () => {
        test('switches active tab, clears content, sends AJAX and pushes history on success', async () => {
            window.history.pushState({}, '', 'http://localhost/league/summer/2024/overview');
            const pushStateSpy = jest.spyOn(window.history, 'pushState');
            document.body.innerHTML = `
                <ul id="myTab">
                    <li><button id="overview-tab" class="active">Overview</button></li>
                    <li><button id="fixtures-tab">Fixtures</button></li>
                </ul>
                <div id="pageContentTab"><span>Page Content</span></div>
                <div id="leagueTabContent">
                    <div id="overview" class="tab-pane active show">Overview Content</div>
                    <div id="fixtures" class="tab-pane fade"></div>
                </div>
            `;

            const linkElem = document.createElement('a');
            const event = { preventDefault: jest.fn(), currentTarget: linkElem };

            global.fetch.mockResolvedValueOnce({
                ok: true,
                text: async () => '<div>Fixtures list</div>'
            });

            await tabDataLink(event, 'league', 12, '2024', '/league/summer/2024/fixtures/', 'fix-99', 'fixtures');

            // Button should now be active
            expect(document.querySelector('#overview-tab').classList.contains('active')).toBe(false);
            expect(document.querySelector('#fixtures-tab').classList.contains('active')).toBe(true);

            // Tab panes swapped
            expect(document.querySelector('#overview').classList.contains('active')).toBe(false);
            expect(document.querySelector('#fixtures').classList.contains('active')).toBe(true);

            // Check fetch call
            const lastCall = global.fetch.mock.calls[0];
            expect(lastCall[0]).toBe('/wp-admin/admin-ajax.php');
            expect(lastCall[1].body).toContain('action=racketmanager_get_tab_data');
            expect(lastCall[1].body).toContain('security=test-nonce-123');
            expect(lastCall[1].body).toContain('target=league');
            expect(lastCall[1].body).toContain('targetId=12');
            expect(lastCall[1].body).toContain('season=2024');
            expect(lastCall[1].body).toContain('tab=fixtures');
            expect(lastCall[1].body).toContain('link_id=fix-99');

            expect(document.querySelector('#fixtures').innerHTML).toBe('<div>Fixtures list</div>');
            expect(pushStateSpy).toHaveBeenCalledWith(
                '<span>Page Content</span>',
                '',
                'http://localhost/league/summer/2024/fixtures/'
            );

            expect(document.querySelector('#leagueTabContent').classList.contains('is-loading')).toBe(false);

            pushStateSpy.mockRestore();
        });

        test('handles tabDataLink error callback', async () => {
            const spyError = jest.spyOn(console, 'error').mockImplementation(() => {});
            document.body.innerHTML = `
                <ul id="myTab"><li><button id="fixtures-tab">Fixtures</button></li></ul>
                <div id="pageContentTab"></div>
                <div id="leagueTabContent">
                    <div id="fixtures"></div>
                </div>
            `;

            const linkElem = document.createElement('a');
            const event = { preventDefault: jest.fn(), currentTarget: linkElem };

            global.fetch.mockRejectedValueOnce(new Error('Could not fetch tab link'));

            await tabDataLink(event, 'league', 12, '2024', '/fixtures/', 'fix-99', 'fixtures');

            expect(spyError).toHaveBeenCalledWith('Tab data link load error:', expect.any(Error));
            expect(document.querySelector('#fixtures .alert-danger').textContent).toBe('Failed to load content');
            expect(document.querySelector('#leagueTabContent').classList.contains('is-loading')).toBe(false);

            spyError.mockRestore();
        });
    });
});
