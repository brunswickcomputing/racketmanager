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
});
