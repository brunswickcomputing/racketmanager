/**
 * Integration tests verifying that the compiled main bundle (src/js/index.js)
 * provides administrative functionality and contracts without double-invoking handlers
 * on either initial DOM elements or dynamically loaded fragments.
 */
import path from 'path';
import { TextEncoder, TextDecoder } from 'util';

global.Uint8Array = Object.getPrototypeOf(Buffer.prototype).constructor;
const esbuild = require('esbuild');
const JSDOMEnvironment = require('jest-environment-jsdom').default;

global.TextEncoder = global.TextEncoder || TextEncoder;
global.TextDecoder = global.TextDecoder || TextDecoder;

const buildMainBundle = () => {
    const entryPoint = path.resolve(__dirname, '../../../../src/js/index.js');
    const result = esbuild.buildSync({
        entryPoints: [entryPoint],
        bundle: true,
        format: 'iife',
        target: 'es2020',
        write: false,
    });
    return result.outputFiles[0].text;
};

const bundleCode = buildMainBundle();

const HTML = `<!DOCTYPE html>
<html>
<body>
  <div class="racketmanager-portal-shell">
    <!-- Initial Form with check-all -->
    <form id="f1">
      <table>
        <thead>
          <tr><th><input type="checkbox" id="master" data-action="check-all" data-target="f1"></th></tr>
        </thead>
        <tbody>
          <tr><td><input type="checkbox" class="row-cb" id="cb1"></td></tr>
          <tr><td><input type="checkbox" class="row-cb" id="cb2"></td></tr>
        </tbody>
      </table>
    </form>

    <!-- Initial notify-teams button -->
    <button id="btn-notify-teams" data-action="notify-teams" data-match-id="101">Notify Teams</button>

    <!-- Initial dropdown cascade -->
    <select id="competition_id" data-action="get-event-dropdown">
      <option value="1">1</option>
      <option value="2">2</option>
    </select>
    <div id="events" style="display:none"></div>

    <!-- Admin date input -->
    <input type="date" id="admin-match-date" data-action="set-match-date" data-index="0" data-max-fixtures="3" value="2026-10-15">
    <input type="text" id="myDatePicker[1]" value="">
    <input type="text" id="myDatePicker[2]" value="">

    <!-- Dynamic container destination -->
    <div id="dynamic-portal-container"></div>
  </div>
</body>
</html>`;

const setupEnvironment = () => {
    const env = new JSDOMEnvironment(
        {
            projectConfig: {
                testEnvironmentOptions: {
                    html: HTML,
                    runScripts: 'outside-only',
                    url: 'http://localhost/manage/competitions',
                },
            },
            globalConfig: {},
        },
        { console }
    );
    const w = env.dom.window;

    const jq = () => ({ ready: () => {}, on: () => {}, autocomplete: () => {} });
    jq.fn = {};
    jq.ajax = jest.fn();
    w.jQuery = w.$ = jq;
    w.ajaxurl = '/wp-admin/admin-ajax.php';
    w.ajax_var = { ajax_nonce: 'test-nonce-456', url: '/wp-admin/admin-ajax.php' };

    const fetchCalls = [];
    w.fetch = jest.fn(async (url, opts = {}) => {
        const bodyStr = opts.body ? String(opts.body) : '';
        const params = new URLSearchParams(bodyStr);
        const data = {};
        for (const [k, v] of params.entries()) {
            data[k] = v;
        }
        fetchCalls.push({ url, opts, data });
        return {
            ok: true,
            status: 200,
            statusText: 'OK',
            headers: { get: () => 'application/json' },
            json: async () => ({ ok: true, data: { msg: 'success' } }),
            text: async () => JSON.stringify({ ok: true, data: { msg: 'success' } }),
        };
    });

    return { env, w, fetchCalls };
};

describe('Portal Bundle Integration (unmocked main bundle in jsdom)', () => {
    let env;
    let w;
    let fetchCalls;

    beforeEach(async () => {
        const setup = setupEnvironment();
        env = setup.env;
        w = setup.w;
        fetchCalls = setup.fetchCalls;

        // Evaluate bundle in outside-only context
        w.eval(bundleCode);

        // If readyState is loading, wait for DOMContentLoaded, otherwise init already ran
        if (w.document.readyState === 'loading') {
            await new Promise((resolve) => {
                w.document.addEventListener('DOMContentLoaded', resolve, { once: true });
            });
        }
    });

    afterEach(async () => {
        if (env) {
            await env.teardown();
        }
    });

    test('window.Racketmanager contracts are exposed and functional', () => {
        expect(w.Racketmanager).toBeDefined();
        expect(typeof w.Racketmanager.checkAll).toBe('function');
        expect(typeof w.Racketmanager.notifyTeams).toBe('function');
        expect(typeof w.Racketmanager.getEventDropdown).toBe('function');
        expect(typeof w.Racketmanager.setMatchDate).toBe('function');
        expect(typeof w.Racketmanager.activaTab).toBe('function');
        expect(typeof w.Racketmanager.emailConstitution).toBe('function');
        expect(typeof w.Racketmanager.notify_open).toBe('function');
        expect(typeof w.Racketmanager.notifyTournamentEntryOpen).toBe('function');
        expect(typeof w.Racketmanager.sendFixtures).toBe('function');
    });

    test('initial page elements execute handlers exactly once', async () => {
        // 1. check-all toggles rows
        const master = w.document.getElementById('master');
        const cb1 = w.document.getElementById('cb1');
        const cb2 = w.document.getElementById('cb2');

        expect(cb1.checked).toBe(false);
        expect(cb2.checked).toBe(false);

        master.click();
        expect(cb1.checked).toBe(true);
        expect(cb2.checked).toBe(true);

        // 2. notify-teams click fires fetch exactly once
        const notifyBtn = w.document.getElementById('btn-notify-teams');
        notifyBtn.click();
        await new Promise((r) => setTimeout(r, 0));

        const notifyCalls = fetchCalls.filter((c) => c.data.action === 'racketmanager_notify_teams');
        expect(notifyCalls.length).toBe(1);
        expect(notifyCalls[0].data.matchId).toBe('101');

        // 3. dropdown cascade change fires fetch exactly once
        const compSelect = w.document.getElementById('competition_id');
        compSelect.value = '2';
        compSelect.dispatchEvent(new w.Event('change', { bubbles: true }));
        await new Promise((r) => setTimeout(r, 0));

        const cascadeCalls = fetchCalls.filter((c) => c.data.action === 'racketmanager_get_event_dropdown');
        expect(cascadeCalls.length).toBe(1);
        expect(cascadeCalls[0].data.competition_id).toBe('2');

        // 4. clicking admin date input does NOT call preventDefault and does NOT trigger fixture date fetch
        const dateInput = w.document.getElementById('admin-match-date');
        const clickEvent = new w.MouseEvent('click', { bubbles: true, cancelable: true });
        dateInput.dispatchEvent(clickEvent);
        await new Promise((r) => setTimeout(r, 0));

        expect(clickEvent.defaultPrevented).toBe(false);
        const fixtureDateCalls = fetchCalls.filter((c) => c.data.action === 'racketmanager_set_fixture_date');
        expect(fixtureDateCalls.length).toBe(0);
    });

    test('injected fragments via rm:content-loaded fire handlers exactly once without duplicate listeners', async () => {
        // Clear initial call history
        fetchCalls.length = 0;

        const container = w.document.getElementById('dynamic-portal-container');
        container.innerHTML = `
          <button id="frag-notify-teams" data-action="notify-teams" data-match-id="555">Notify Frag</button>
          <select id="frag-league" data-action="get-league-dropdown">
            <option value="10">L10</option>
            <option value="20">L20</option>
          </select>
          <div id="leagues" style="display:none"></div>
          <input type="date" id="frag-date-input" data-action="set-match-date" value="2026-11-20">
        `;

        // Dispatch rm:content-loaded for the fragment
        container.dispatchEvent(new w.CustomEvent('rm:content-loaded', {
            bubbles: true,
            detail: { container },
        }));

        // 1. Fragment notify-teams button clicked
        const fragNotifyBtn = w.document.getElementById('frag-notify-teams');
        fragNotifyBtn.click();
        await new Promise((r) => setTimeout(r, 0));

        const notifyCalls = fetchCalls.filter((c) => c.data.action === 'racketmanager_notify_teams');
        expect(notifyCalls.length).toBe(1);
        expect(notifyCalls[0].data.matchId).toBe('555');

        // 2. Fragment dropdown cascade change
        const fragLeague = w.document.getElementById('frag-league');
        fragLeague.value = '20';
        fragLeague.dispatchEvent(new w.Event('change', { bubbles: true }));
        await new Promise((r) => setTimeout(r, 0));

        const cascadeCalls = fetchCalls.filter((c) => c.data.action === 'racketmanager_get_league_dropdown');
        expect(cascadeCalls.length).toBe(1);
        expect(cascadeCalls[0].data.event_id).toBe('20');

        // 3. Fragment admin date input click
        const fragDateInput = w.document.getElementById('frag-date-input');
        const fragClick = new w.MouseEvent('click', { bubbles: true, cancelable: true });
        fragDateInput.dispatchEvent(fragClick);
        await new Promise((r) => setTimeout(r, 0));

        expect(fragClick.defaultPrevented).toBe(false);
        const fixtureDateCalls = fetchCalls.filter((c) => c.data.action === 'racketmanager_set_fixture_date');
        expect(fixtureDateCalls.length).toBe(0);
    });

    test('injected fragments with activate-tab marker activate tab and mark element as handled on rm:content-loaded', () => {
        const container = w.document.getElementById('dynamic-portal-container');
        container.innerHTML = `
          <ul class="nav nav-tabs" id="myTabs" role="tablist">
            <li class="nav-item" role="presentation">
              <button class="nav-link active" id="tab-overview-btn" data-bs-toggle="tab" data-bs-target="#tab-overview" type="button" role="tab">Overview</button>
            </li>
            <li class="nav-item" role="presentation">
              <button class="nav-link" id="tab-config-btn" data-bs-toggle="tab" data-bs-target="#tab-config" type="button" role="tab">Config</button>
            </li>
          </ul>
          <div class="tab-content">
            <div id="tab-overview" class="tab-pane active show" role="tabpanel">Overview Content</div>
            <div id="tab-config" class="tab-pane fade" role="tabpanel">Config Content</div>
          </div>
          <div hidden data-action="activate-tab" data-tabid="tab-config"></div>
        `;

        const marker = container.querySelector('[data-action="activate-tab"]');
        expect(marker.hasAttribute('data-tab-activated')).toBe(false);

        container.dispatchEvent(new w.CustomEvent('rm:content-loaded', {
            bubbles: true,
            detail: { container },
        }));

        expect(marker.getAttribute('data-tab-activated')).toBe('true');
        const configBtn = container.querySelector('#tab-config-btn');
        const overviewBtn = container.querySelector('#tab-overview-btn');
        const configPane = container.querySelector('#tab-config');
        const overviewPane = container.querySelector('#tab-overview');

        expect(configBtn.classList.contains('active')).toBe(true);
        expect(overviewBtn.classList.contains('active')).toBe(false);
        expect(configPane.classList.contains('active')).toBe(true);
        expect(overviewPane.classList.contains('active')).toBe(false);
    });

    test('injected fragments with activate-tab marker activate tab via bootstrap.Tab when available', () => {
        const showMock = jest.fn();
        w.bootstrap = {
            Tab: {
                getOrCreateInstance: jest.fn(() => ({ show: showMock })),
            },
        };

        const container = w.document.getElementById('dynamic-portal-container');
        container.innerHTML = `
          <ul class="nav nav-tabs" id="myTabs2" role="tablist">
            <li class="nav-item">
              <button class="nav-link active" id="tab-a-btn" data-bs-target="#tab-a">Tab A</button>
            </li>
            <li class="nav-item">
              <button class="nav-link" id="tab-b-btn" data-bs-target="#tab-b">Tab B</button>
            </li>
          </ul>
          <div hidden data-action="activate-tab" data-tabid="tab-b"></div>
        `;

        const marker = container.querySelector('[data-action="activate-tab"]');
        container.dispatchEvent(new w.CustomEvent('rm:content-loaded', {
            bubbles: true,
            detail: { container },
        }));

        expect(marker.getAttribute('data-tab-activated')).toBe('true');
        expect(w.bootstrap.Tab.getOrCreateInstance).toHaveBeenCalledWith(container.querySelector('#tab-b-btn'));
        expect(showMock).toHaveBeenCalled();

        delete w.bootstrap;
    });

    test('injected fragments with notification buttons dispatch through the bridge via data-action clicks', async () => {
        fetchCalls.length = 0;

        const container = w.document.getElementById('dynamic-portal-container');
        container.innerHTML = `
          <button id="frag-email-constitution" data-action="email-constitution" data-event-id="101">
            <span class="btn-label-email">Email Constitution</span>
          </button>
          <button id="frag-notify-open" data-action="notify-open" data-competition-id="202" data-season="2026">
            <span class="btn-label-notify">Notify Open</span>
          </button>
          <button id="frag-notify-tournament" data-action="notify-tournament-entry-open" data-tournament-id="303">
            <span class="btn-label-tourn">Notify Tournament</span>
          </button>
          <button id="frag-send-fixtures" data-action="send-fixtures" data-event-id="404">
            <span class="btn-label-fixtures">Send Fixtures</span>
          </button>
        `;

        container.dispatchEvent(new w.CustomEvent('rm:content-loaded', {
            bubbles: true,
            detail: { container },
        }));

        // 1. Email Constitution (click child element)
        const emailLabel = container.querySelector('.btn-label-email');
        const emailClick = new w.MouseEvent('click', { bubbles: true, cancelable: true });
        emailLabel.dispatchEvent(emailClick);
        await new Promise((r) => setTimeout(r, 0));

        expect(emailClick.defaultPrevented).toBe(true);
        const emailCalls = fetchCalls.filter((c) => c.data.action === 'racketmanager_email_constitution');
        expect(emailCalls.length).toBe(1);
        expect(emailCalls[0].data.eventId).toBe('101');

        // 2. Notify Open (click child element)
        const notifyLabel = container.querySelector('.btn-label-notify');
        const notifyClick = new w.MouseEvent('click', { bubbles: true, cancelable: true });
        notifyLabel.dispatchEvent(notifyClick);
        await new Promise((r) => setTimeout(r, 0));

        expect(notifyClick.defaultPrevented).toBe(true);
        const notifyOpenCalls = fetchCalls.filter((c) => c.data.action === 'racketmanager_notify_competition_entries_open');
        expect(notifyOpenCalls.length).toBe(1);
        expect(notifyOpenCalls[0].data.competitionId).toBe('202');
        expect(notifyOpenCalls[0].data.season).toBe('2026');

        // 3. Notify Tournament Entry Open (click child element)
        const tournLabel = container.querySelector('.btn-label-tourn');
        const tournClick = new w.MouseEvent('click', { bubbles: true, cancelable: true });
        tournLabel.dispatchEvent(tournClick);
        await new Promise((r) => setTimeout(r, 0));

        expect(tournClick.defaultPrevented).toBe(true);
        const tournCalls = fetchCalls.filter((c) => c.data.action === 'racketmanager_notify_tournament_entries_open');
        expect(tournCalls.length).toBe(1);
        expect(tournCalls[0].data.tournamentId).toBe('303');

        // 4. Send Fixtures (click child element)
        const fixturesLabel = container.querySelector('.btn-label-fixtures');
        const fixturesClick = new w.MouseEvent('click', { bubbles: true, cancelable: true });
        fixturesLabel.dispatchEvent(fixturesClick);
        await new Promise((r) => setTimeout(r, 0));

        expect(fixturesClick.defaultPrevented).toBe(true);
        const fixturesCalls = fetchCalls.filter((c) => c.data.action === 'racketmanager_send_fixtures');
        expect(fixturesCalls.length).toBe(1);
        expect(fixturesCalls[0].data.eventId).toBe('404');
    });
});
