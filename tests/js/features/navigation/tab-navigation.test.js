/**
 * @jest-environment jsdom
 */

import { initializeActivateTab, activaTab } from '../../../../src/js/features/navigation/activate-tab.js';
import { switchTab, initializeSwitchTab } from '../../../../src/js/features/navigation/switch-tab.js';

describe('features/navigation/tab-navigation', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
    });

    afterEach(() => {
        jest.restoreAllMocks();
    });

    describe('activate-tab', () => {
        test('activates tab from dataset.tabid', () => {
            document.body.innerHTML = `
                <div class="nav-tabs">
                    <button class="nav-link" data-bs-target="#login-pane">Login</button>
                    <button class="nav-link active" data-bs-target="#register-pane">Register</button>
                </div>
                <div class="tab-content">
                    <div id="login-pane" class="tab-pane fade">Login content</div>
                    <div id="register-pane" class="tab-pane active show">Register content</div>
                </div>
                <div data-action="activate-tab" data-tabid="login-pane"></div>
            `;

            initializeActivateTab();

            const loginBtn = document.querySelector('button[data-bs-target="#login-pane"]');
            const loginPane = document.getElementById('login-pane');
            expect(loginBtn.classList.contains('active')).toBe(true);
            expect(loginPane.classList.contains('active')).toBe(true);
        });

        test('falls back to getAttribute("data-tabid") when dataset is unavailable or element uses attribute', () => {
            document.body.innerHTML = `
                <div class="nav-tabs">
                    <button class="nav-link active" data-bs-target="#tab-a">Tab A</button>
                    <button class="nav-link" data-bs-target="#tab-b">Tab B</button>
                </div>
                <div class="tab-content">
                    <div id="tab-a" class="tab-pane active show">A</div>
                    <div id="tab-b" class="tab-pane fade">B</div>
                </div>
            `;

            const activator = document.createElement('div');
            activator.setAttribute('data-action', 'activate-tab');
            activator.setAttribute('data-tabid', 'tab-b');
            document.body.appendChild(activator);

            initializeActivateTab();

            const btnB = document.querySelector('button[data-bs-target="#tab-b"]');
            expect(btnB.classList.contains('active')).toBe(true);
        });

        test('uses native bootstrap.Tab instance when available', () => {
            document.body.innerHTML = `
                <div class="nav-tabs">
                    <button class="nav-link" data-bs-target="#tab-plugin">Plugin Tab</button>
                </div>
            `;
            const showSpy = jest.fn();
            globalThis.bootstrap = {
                Tab: {
                    getOrCreateInstance: jest.fn(() => ({
                        show: showSpy
                    }))
                }
            };

            try {
                const activator = document.createElement('div');
                activator.setAttribute('data-action', 'activate-tab');
                activator.setAttribute('data-tabid', 'tab-plugin');
                document.body.appendChild(activator);

                initializeActivateTab();

                expect(globalThis.bootstrap.Tab.getOrCreateInstance).toHaveBeenCalled();
                expect(showSpy).toHaveBeenCalled();
            } finally {
                delete globalThis.bootstrap;
            }
        });

        test('activates navbar tabs and pill tabs', () => {
            document.body.innerHTML = `
                <div class="navbar-nav">
                    <button class="nav-link" data-bs-target="#nav-pane">Nav</button>
                </div>
                <div class="nav-pills">
                    <button class="nav-link" data-bs-target="#pill-pane">Pill</button>
                </div>
                <div class="tab-content">
                    <div id="nav-pane" class="tab-pane fade">Nav content</div>
                    <div id="pill-pane" class="tab-pane fade">Pill content</div>
                </div>
                <div data-action="activate-tab" data-tabid="nav-pane"></div>
            `;

            initializeActivateTab();

            const navBtn = document.querySelector('button[data-bs-target="#nav-pane"]');
            const navPane = document.getElementById('nav-pane');
            expect(navBtn.classList.contains('active')).toBe(true);
            expect(navPane.classList.contains('active')).toBe(true);

            // Now activate pill-pane with second marker
            const markerPill = document.createElement('div');
            markerPill.setAttribute('data-action', 'activate-tab');
            markerPill.setAttribute('data-tabid', 'pill-pane');
            document.body.appendChild(markerPill);

            initializeActivateTab();

            const pillBtn = document.querySelector('button[data-bs-target="#pill-pane"]');
            const pillPane = document.getElementById('pill-pane');
            expect(pillBtn.classList.contains('active')).toBe(true);
            expect(pillPane.classList.contains('active')).toBe(true);
        });

        test('is scoped to root element and marks handled elements with data-tab-activated', () => {
            const root1 = document.createElement('div');
            root1.innerHTML = `
                <div class="nav-tabs">
                    <button class="nav-link" data-bs-target="#tab-root1">Root 1</button>
                </div>
                <div id="tab-root1" class="tab-pane fade"></div>
                <div id="marker1" data-action="activate-tab" data-tabid="tab-root1"></div>
            `;
            const root2 = document.createElement('div');
            root2.innerHTML = `
                <div class="nav-tabs">
                    <button class="nav-link" data-bs-target="#tab-root2">Root 2</button>
                </div>
                <div id="tab-root2" class="tab-pane fade"></div>
                <div id="marker2" data-action="activate-tab" data-tabid="tab-root2"></div>
            `;
            document.body.appendChild(root1);
            document.body.appendChild(root2);

            // Run scoped to root1 only
            initializeActivateTab(root1);

            const btn1 = root1.querySelector('button[data-bs-target="#tab-root1"]');
            const btn2 = root2.querySelector('button[data-bs-target="#tab-root2"]');
            const marker1 = root1.querySelector('#marker1');
            const marker2 = root2.querySelector('#marker2');

            expect(btn1.classList.contains('active')).toBe(true);
            expect(marker1.getAttribute('data-tab-activated')).toBe('true');

            // root2 marker should NOT have been activated yet
            expect(btn2.classList.contains('active')).toBe(false);
            expect(marker2.hasAttribute('data-tab-activated')).toBe(false);
        });

        test('does not re-activate already handled markers on subsequent calls', () => {
            document.body.innerHTML = `
                <div class="nav-tabs">
                    <button id="btn-a" class="nav-link" data-bs-target="#pane-a">A</button>
                    <button id="btn-b" class="nav-link" data-bs-target="#pane-b">B</button>
                </div>
                <div class="tab-content">
                    <div id="pane-a" class="tab-pane fade">A</div>
                    <div id="pane-b" class="tab-pane fade">B</div>
                </div>
                <div id="marker-a" data-action="activate-tab" data-tabid="pane-a"></div>
            `;

            initializeActivateTab();
            expect(document.getElementById('btn-a').classList.contains('active')).toBe(true);

            // Manually switch to B
            activaTab('pane-b');
            expect(document.getElementById('btn-b').classList.contains('active')).toBe(true);
            expect(document.getElementById('btn-a').classList.contains('active')).toBe(false);

            // Re-run initializeActivateTab - pane-a marker was already activated, so B should remain active
            initializeActivateTab();
            expect(document.getElementById('btn-b').classList.contains('active')).toBe(true);
            expect(document.getElementById('btn-a').classList.contains('active')).toBe(false);
        });

        test('does nothing when no marker is present', () => {
            document.body.innerHTML = `
                <div class="nav-tabs">
                    <button class="nav-link" data-bs-target="#tab-none">None</button>
                </div>
            `;
            expect(() => initializeActivateTab()).not.toThrow();
            const btn = document.querySelector('button[data-bs-target="#tab-none"]');
            expect(btn.classList.contains('active')).toBe(false);
        });
    });

    describe('switch-tab', () => {
        test('switches to tab-grid and tab-list via dataset.tabid across multiple match-group containers', () => {
            document.body.innerHTML = `
                <div class="match-group outer">
                    <div class="match-group inner-1"></div>
                    <div class="match-group inner-2"></div>
                </div>
                <div class="match match--list"></div>
                <div class="match match--list"></div>
                <button id="tab-list" class="active">List</button>
                <button id="tab-grid">Grid</button>
                <button id="btnGrid" data-action="switch-tab" data-tabid="tab-grid">Switch Grid</button>
                <button id="btnList" data-action="switch-tab" data-tabid="tab-list">Switch List</button>
            `;

            initializeSwitchTab();

            const btnGrid = document.getElementById('btnGrid');
            btnGrid.click();

            const matchGroups = document.querySelectorAll('.match-group');
            expect(matchGroups).toHaveLength(3);
            matchGroups.forEach(mg => {
                expect(mg.classList.contains('match-group--grid')).toBe(true);
            });
            document.querySelectorAll('.match').forEach(m => {
                expect(m.classList.contains('match--list')).toBe(false);
            });
            expect(document.getElementById('tab-grid').classList.contains('active')).toBe(true);
            expect(document.getElementById('tab-list').classList.contains('active')).toBe(false);

            const btnList = document.getElementById('btnList');
            btnList.click();

            matchGroups.forEach(mg => {
                expect(mg.classList.contains('match-group--grid')).toBe(false);
            });
            document.querySelectorAll('.match').forEach(m => {
                expect(m.classList.contains('match--list')).toBe(true);
            });
            expect(document.getElementById('tab-list').classList.contains('active')).toBe(true);
            expect(document.getElementById('tab-grid').classList.contains('active')).toBe(false);
        });

        test('handles element without dataset.tabid safely', () => {
            const btn = document.createElement('button');
            expect(() => switchTab(btn)).not.toThrow();
        });
    });
});
