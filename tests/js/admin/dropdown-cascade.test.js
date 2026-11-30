/**
 * Tests for admin dropdown cascade requests: payloads, rendering, error and completion handling.
 */
import {
  getEventDropdown,
  getLeagueDropdown,
  getSeasonDropdown,
  getMatchDropdown,
  invokeRacketmanagerMethod,
  handleDropdownChange,
  registerDropdownCascades,
  _resetDropdownRequests,
} from '../../../src/js/admin/features/dropdowns/dropdown-cascade.js';

describe('Admin feature: dropdown-cascade requests', () => {
  let container;
  let originalFetch;
  let mockFetch;

  const getFetchCall = () => {
    const call = mockFetch.mock.calls[0];
    if (!call) return null;
    const url = call[0];
    const options = call[1];
    const params = new URLSearchParams(options.body);
    const bodyObj = {};
    for (const [k, v] of params.entries()) {
      bodyObj[k] = v;
    }
    return { url, options, data: bodyObj };
  };

  beforeEach(() => {
    _resetDropdownRequests();
    window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'test-nonce-123' };
    originalFetch = global.fetch;
    mockFetch = jest.fn();
    global.fetch = mockFetch;

    container = document.createElement('div');
    container.innerHTML = `
      <div id="events"></div>
      <div id="leagues" style="display:block;"></div>
      <div id="seasons" style="display:block;"></div>
      <div id="matches"></div>
    `;
    document.body.appendChild(container);
  });

  afterEach(() => {
    _resetDropdownRequests();
    document.body.removeChild(container);
    if (originalFetch !== undefined) {
      global.fetch = originalFetch;
    } else {
      delete global.fetch;
    }
    jest.clearAllMocks();
  });

  describe('getEventDropdown', () => {
    it('hides leagues and seasons and posts the competition id with nonce', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: '<option value="1">Event 1</option>' }),
      });

      await getEventDropdown(3);

      expect(document.querySelector('#leagues').style.display).toBe('none');
      expect(document.querySelector('#seasons').style.display).toBe('none');
      expect(getFetchCall().url).toBe('/wp-admin/admin-ajax.php');
      expect(getFetchCall().data).toEqual({
        competition_id: '3',
        action: 'racketmanager_get_event_dropdown',
        security: 'test-nonce-123',
      });
    });

    it('renders returned markup into #events and shows the container on complete', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: '<option value="5">Event 5</option>' }),
      });

      await getEventDropdown(3);

      const el = document.querySelector('#events');
      expect(el.innerHTML).toBe('<option value="5">Event 5</option>');
      expect(el.style.display).toBe('');
    });

    it('renders responseJSON message in #events with message-error on failure', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Bad Request',
        json: async () => ({ data: 'Competition not found' }),
      });

      await getEventDropdown(3);

      const el = document.querySelector('#events');
      expect(el.textContent).toBe('Competition not found');
      expect(el.classList.contains('message-error')).toBe(true);
      expect(el.style.display).toBe('');
    });

    it('falls back to statusText when responseJSON is absent', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Bad Gateway',
        json: async () => { throw new Error('Not JSON'); },
      });

      await getEventDropdown(3);

      expect(document.querySelector('#events').textContent).toBe('Bad Gateway');
    });

    it('still hides sections but sends no request when fetch is unavailable', async () => {
      delete global.fetch;
      await getEventDropdown(3);

      expect(document.querySelector('#leagues').style.display).toBe('none');
      expect(mockFetch).not.toHaveBeenCalled();
    });

    it('handles missing DOM elements in getEventDropdown gracefully', async () => {
      container.innerHTML = '';
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'ok' }),
      });

      await expect(getEventDropdown(3)).resolves.not.toThrow();
    });
  });

  describe('getLeagueDropdown', () => {
    it('hides seasons only and posts the event id with nonce', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: '<option value="2">Division 2</option>' }),
      });

      await getLeagueDropdown(5);

      expect(document.querySelector('#seasons').style.display).toBe('none');
      expect(document.querySelector('#leagues').style.display).toBe('');
      expect(getFetchCall().data).toEqual({
        event_id: '5',
        action: 'racketmanager_get_league_dropdown',
        security: 'test-nonce-123',
      });
    });

    it('renders responseJSON message in #leagues with message-error on failure', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Bad Request',
        json: async () => ({ data: 'Event closed' }),
      });

      await getLeagueDropdown(5);

      const el = document.querySelector('#leagues');
      expect(el.textContent).toBe('Event closed');
      expect(el.classList.contains('message-error')).toBe(true);
      expect(el.style.display).toBe('');
    });

    it('falls back to statusText on error when responseJSON is absent', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Gateway Timeout',
        json: async () => { throw new Error('Not JSON'); },
      });

      await getLeagueDropdown(5);

      const el = document.querySelector('#leagues');
      expect(el.textContent).toBe('Gateway Timeout');
      expect(el.classList.contains('message-error')).toBe(true);
    });

    it('renders returned markup in #leagues on success', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: '<option value="2">Division 2</option>' }),
      });

      await getLeagueDropdown(5);

      const el = document.querySelector('#leagues');
      expect(el.innerHTML).toBe('<option value="2">Division 2</option>');
    });

    it('handles missing DOM elements in getLeagueDropdown gracefully', async () => {
      container.innerHTML = '';
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'ok' }),
      });

      await expect(getLeagueDropdown(5)).resolves.not.toThrow();
    });

    it('still hides seasons but sends no request when fetch is unavailable', async () => {
      delete global.fetch;
      await getLeagueDropdown(5);

      expect(document.querySelector('#seasons').style.display).toBe('none');
      expect(mockFetch).not.toHaveBeenCalled();
    });
  });

  describe('getSeasonDropdown', () => {
    it('posts the league id with nonce and renders seasons on success', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: '<option value="2026">2026</option>' }),
      });

      await getSeasonDropdown(12);

      expect(getFetchCall().data).toEqual({
        league_id: '12',
        action: 'racketmanager_get_season_dropdown',
        security: 'test-nonce-123',
      });
      expect(document.querySelector('#seasons').innerHTML).toBe('<option value="2026">2026</option>');
      expect(document.querySelector('#seasons').style.display).toBe('');
    });

    it('renders responseJSON message in #seasons with message-error on failure', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Bad Request',
        json: async () => ({ data: 'League not found' }),
      });

      await getSeasonDropdown(12);

      const el = document.querySelector('#seasons');
      expect(el.textContent).toBe('League not found');
      expect(el.classList.contains('message-error')).toBe(true);
      expect(el.style.display).toBe('');
    });

    it('falls back to statusText on error when responseJSON is absent', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Not Found',
        json: async () => { throw new Error('Not JSON'); },
      });

      await getSeasonDropdown(12);

      const el = document.querySelector('#seasons');
      expect(el.textContent).toBe('Not Found');
      expect(el.classList.contains('message-error')).toBe(true);
    });

    it('handles missing DOM elements in getSeasonDropdown gracefully', async () => {
      container.innerHTML = '';
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'ok' }),
      });

      await expect(getSeasonDropdown(12)).resolves.not.toThrow();
    });

    it('sends no request when fetch is unavailable', async () => {
      delete global.fetch;
      await getSeasonDropdown(12);

      expect(mockFetch).not.toHaveBeenCalled();
    });
  });

  describe('getMatchDropdown', () => {
    it('posts league id and season with nonce and renders matches on success', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: '<option value="101">Match 101</option>' }),
      });

      await getMatchDropdown(12, '2026');

      expect(getFetchCall().data).toEqual({
        league_id: '12',
        season: '2026',
        action: 'racketmanager_get_match_dropdown',
        security: 'test-nonce-123',
      });
      expect(document.querySelector('#matches').innerHTML).toBe('<option value="101">Match 101</option>');
    });

    it('shows #matches and renders error with message-error on failure', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Server Error',
        json: async () => { throw new Error('Not JSON'); },
      });

      await getMatchDropdown(12, '2026');

      const el = document.querySelector('#matches');
      expect(el.textContent).toBe('Server Error');
      expect(el.classList.contains('message-error')).toBe(true);
      expect(el.style.display).toBe('');
    });

    it('renders responseJSON error data in #matches on failure when present', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Server Error',
        json: async () => ({ data: 'No matches scheduled' }),
      });

      await getMatchDropdown(12, '2026');

      const el = document.querySelector('#matches');
      expect(el.textContent).toBe('No matches scheduled');
      expect(el.classList.contains('message-error')).toBe(true);
      expect(el.style.display).toBe('');
    });

    it('handles missing DOM elements in getMatchDropdown gracefully', async () => {
      container.innerHTML = '';
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'ok' }),
      });

      await expect(getMatchDropdown(12, '2026')).resolves.not.toThrow();
    });

    it('sends no request when fetch is unavailable', async () => {
      delete global.fetch;
      await getMatchDropdown(12, '2026');

      expect(mockFetch).not.toHaveBeenCalled();
    });
  });

  describe('registerDropdownCascades', () => {
    let actionsContainer;

    beforeEach(() => {
      actionsContainer = document.createElement('div');
      document.body.appendChild(actionsContainer);

      window.Racketmanager = window.Racketmanager || {};
      window.Racketmanager.getEventDropdown = jest.fn();
      window.Racketmanager.getLeagueDropdown = jest.fn();
      window.Racketmanager.getSeasonDropdown = jest.fn();
      window.Racketmanager.getMatchDropdown = jest.fn();
    });

    afterEach(() => {
      document.body.removeChild(actionsContainer);
      delete window.Racketmanager.getEventDropdown;
      delete window.Racketmanager.getLeagueDropdown;
      delete window.Racketmanager.getSeasonDropdown;
      delete window.Racketmanager.getMatchDropdown;
    });

    it('returns early when root is null or lacks addEventListener', () => {
      expect(() => registerDropdownCascades(null)).not.toThrow();
      expect(() => registerDropdownCascades({})).not.toThrow();
    });

    it('does not re-register listeners when called twice on the same root', () => {
      const root = document.createElement('div');
      registerDropdownCascades(root);
      registerDropdownCascades(root);

      const select = document.createElement('select');
      select.setAttribute('data-action', 'get-event-dropdown');
      select.innerHTML = '<option value="42" selected>42</option>';
      root.appendChild(select);

      select.dispatchEvent(new Event('change', { bubbles: true }));
      expect(window.Racketmanager.getEventDropdown).toHaveBeenCalledTimes(1);
    });

    it('dispatches get-event-dropdown, get-league-dropdown, and get-season-dropdown on change', () => {
      const root = document.createElement('div');
      registerDropdownCascades(root);

      const selEvent = document.createElement('select');
      selEvent.setAttribute('data-action', 'get-event-dropdown');
      selEvent.innerHTML = '<option value="10" selected>10</option>';
      root.appendChild(selEvent);
      selEvent.dispatchEvent(new Event('change', { bubbles: true }));
      expect(window.Racketmanager.getEventDropdown).toHaveBeenCalledWith('10');

      const selLeague = document.createElement('select');
      selLeague.setAttribute('data-action', 'get-league-dropdown');
      selLeague.innerHTML = '<option value="20" selected>20</option>';
      root.appendChild(selLeague);
      selLeague.dispatchEvent(new Event('change', { bubbles: true }));
      expect(window.Racketmanager.getLeagueDropdown).toHaveBeenCalledWith('20');

      const selSeason = document.createElement('select');
      selSeason.setAttribute('data-action', 'get-season-dropdown');
      selSeason.innerHTML = '<option value="30" selected>30</option>';
      root.appendChild(selSeason);
      selSeason.dispatchEvent(new Event('change', { bubbles: true }));
      expect(window.Racketmanager.getSeasonDropdown).toHaveBeenCalledWith('30');
    });

    it('dispatches get-match-dropdown reading data-league-id and dataset fallback', () => {
      const root = document.createElement('div');
      registerDropdownCascades(root);

      const selMatch = document.createElement('select');
      selMatch.setAttribute('data-action', 'get-match-dropdown');
      selMatch.setAttribute('data-league-id', '99');
      selMatch.innerHTML = '<option value="2026" selected>2026</option>';
      root.appendChild(selMatch);

      selMatch.dispatchEvent(new Event('change', { bubbles: true }));
      expect(window.Racketmanager.getMatchDropdown).toHaveBeenCalledWith('99', '2026');
    });

    it('does nothing when changed element has no action, empty action, or missing Racketmanager', () => {
      const root = document.createElement('div');
      registerDropdownCascades(root);

      const plain = document.createElement('select');
      root.appendChild(plain);
      plain.dispatchEvent(new Event('change', { bubbles: true }));

      plain.setAttribute('data-action', '');
      plain.dispatchEvent(new Event('change', { bubbles: true }));

      plain.setAttribute('data-action', 'unknown-dropdown-action');
      plain.dispatchEvent(new Event('change', { bubbles: true }));

      // Missing Racketmanager functions
      delete window.Racketmanager.getEventDropdown;
      delete window.Racketmanager.getLeagueDropdown;
      delete window.Racketmanager.getSeasonDropdown;
      delete window.Racketmanager.getMatchDropdown;

      for (const act of ['get-event-dropdown', 'get-league-dropdown', 'get-season-dropdown', 'get-match-dropdown']) {
        plain.setAttribute('data-action', act);
        expect(() => plain.dispatchEvent(new Event('change', { bubbles: true }))).not.toThrow();
      }
    });

    it('registers on document by default when root parameter is omitted', () => {
      try {
        registerDropdownCascades();
        expect(document.__rmDropdownCascadesRegistered).toBe(true);
      } finally {
        delete document.__rmDropdownCascadesRegistered;
      }
    });

    it('handles change events when target lacks closest method', () => {
      const root = document.createElement('div');
      registerDropdownCascades(root);

      const ev = new Event('change', { bubbles: true });
      Object.defineProperty(ev, 'target', { value: {} });

      expect(() => root.dispatchEvent(ev)).not.toThrow();
    });

    it('resolves action via dataset.action when getAttribute returns null', () => {
      const root = document.createElement('div');
      registerDropdownCascades(root);

      const el = document.createElement('select');
      el.dataset.action = 'get-event-dropdown';
      el.innerHTML = '<option value="55" selected>55</option>';
      const origGetAttribute = el.getAttribute.bind(el);
      el.getAttribute = jest.fn((name) => (name === 'data-action' ? null : origGetAttribute(name)));
      root.appendChild(el);

      el.dispatchEvent(new Event('change', { bubbles: true }));
      expect(window.Racketmanager.getEventDropdown).toHaveBeenCalledWith('55');
    });

    it('resolves leagueId via dataset.leagueId when getAttribute returns null', () => {
      const root = document.createElement('div');
      registerDropdownCascades(root);

      const el = document.createElement('select');
      el.setAttribute('data-action', 'get-match-dropdown');
      el.dataset.leagueId = '88';
      el.innerHTML = '<option value="2027" selected>2027</option>';
      const origGetAttribute = el.getAttribute.bind(el);
      el.getAttribute = jest.fn((name) => (name === 'data-league-id' ? null : origGetAttribute(name)));
      root.appendChild(el);

      el.dispatchEvent(new Event('change', { bubbles: true }));
      expect(window.Racketmanager.getMatchDropdown).toHaveBeenCalledWith('88', '2027');
    });

    it('handles element with null dataset when data-action attribute is empty', () => {
      const root = document.createElement('div');
      registerDropdownCascades(root);

      const el = document.createElement('select');
      el.setAttribute('data-action', '');
      Object.defineProperty(el, 'dataset', { value: null, configurable: true });
      root.appendChild(el);

      expect(() => el.dispatchEvent(new Event('change', { bubbles: true }))).not.toThrow();
    });

    it('handles element where data-action attribute is empty and dataset.action is missing', () => {
      const root = document.createElement('div');
      registerDropdownCascades(root);

      const el = document.createElement('select');
      el.setAttribute('data-action', '');
      root.appendChild(el);

      expect(() => el.dispatchEvent(new Event('change', { bubbles: true }))).not.toThrow();
    });

    it('handles get-match-dropdown when dataset is null and data-league-id attribute is null', () => {
      const root = document.createElement('div');
      registerDropdownCascades(root);

      const el = document.createElement('select');
      el.setAttribute('data-action', 'get-match-dropdown');
      const origGetAttribute = el.getAttribute.bind(el);
      el.getAttribute = jest.fn((name) => (name === 'data-league-id' ? null : origGetAttribute(name)));
      Object.defineProperty(el, 'dataset', { value: null, configurable: true });
      el.innerHTML = '<option value="2028" selected>2028</option>';
      root.appendChild(el);

      el.dispatchEvent(new Event('change', { bubbles: true }));
      expect(window.Racketmanager.getMatchDropdown).toHaveBeenCalledWith(null, '2028');
    });
  });

  describe('invokeRacketmanagerMethod helper', () => {
    it('invokes existing method with arguments', () => {
      window.Racketmanager = {
        testMethod: jest.fn(),
      };
      invokeRacketmanagerMethod('testMethod', 'a', 123);
      expect(window.Racketmanager.testMethod).toHaveBeenCalledWith('a', 123);
      delete window.Racketmanager;
    });

    it('does not throw when window.Racketmanager or method is missing', () => {
      delete window.Racketmanager;
      expect(() => invokeRacketmanagerMethod('nonExistent', 1)).not.toThrow();

      window.Racketmanager = { other: 'not-a-func' };
      expect(() => invokeRacketmanagerMethod('other', 1)).not.toThrow();
      expect(() => invokeRacketmanagerMethod('missing', 1)).not.toThrow();
      delete window.Racketmanager;
    });
  });

  describe('handleDropdownChange helper', () => {
    beforeEach(() => {
      window.Racketmanager = {
        getEventDropdown: jest.fn(),
        getLeagueDropdown: jest.fn(),
        getSeasonDropdown: jest.fn(),
        getMatchDropdown: jest.fn(),
      };
    });

    afterEach(() => {
      delete window.Racketmanager;
    });

    it('returns early when target or closest is not available', () => {
      expect(() => handleDropdownChange({})).not.toThrow();
      expect(() => handleDropdownChange({ target: null })).not.toThrow();
      expect(() => handleDropdownChange({ target: {} })).not.toThrow();
    });

    it('dispatches actionMap actions directly', () => {
      const select = document.createElement('select');
      select.dataset.action = 'get-event-dropdown';
      select.innerHTML = '<option value="99" selected>99</option>';

      handleDropdownChange({ target: select });
      expect(window.Racketmanager.getEventDropdown).toHaveBeenCalledWith('99');
    });

    it('dispatches get-match-dropdown directly with leagueId', () => {
      const select = document.createElement('select');
      select.dataset.action = 'get-match-dropdown';
      select.dataset.leagueId = '50';
      select.innerHTML = '<option value="2026" selected>2026</option>';

      handleDropdownChange({ target: select });
      expect(window.Racketmanager.getMatchDropdown).toHaveBeenCalledWith('50', '2026');
    });

    it('does not dispatch or match inherited Object prototype properties or unmapped actions', () => {
      const select = document.createElement('select');
      select.innerHTML = '<option value="val" selected>val</option>';

      const prototypeKeys = ['constructor', 'toString', 'valueOf', '__proto__', 'isPrototypeOf', 'propertyIsEnumerable', 'unmapped-action'];
      for (const actionKey of prototypeKeys) {
        select.dataset.action = actionKey;
        handleDropdownChange({ target: select });
      }

      expect(window.Racketmanager.getEventDropdown).not.toHaveBeenCalled();
      expect(window.Racketmanager.getLeagueDropdown).not.toHaveBeenCalled();
      expect(window.Racketmanager.getSeasonDropdown).not.toHaveBeenCalled();
      expect(window.Racketmanager.getMatchDropdown).not.toHaveBeenCalled();
    });
  });

  describe('out-of-order race conditions and abort handling', () => {
    it('ignores superseded earlier response when later response arrives first', async () => {
      let resolveFirst;
      const firstPromise = new Promise((resolve) => {
        resolveFirst = resolve;
      });

      let resolveSecond;
      const secondPromise = new Promise((resolve) => {
        resolveSecond = resolve;
      });

      mockFetch
        .mockReturnValueOnce(firstPromise)
        .mockReturnValueOnce(secondPromise);

      // Start first request (competition 1)
      const p1 = getEventDropdown(1);
      // Start second request (competition 2)
      const p2 = getEventDropdown(2);

      expect(mockFetch).toHaveBeenCalledTimes(2);
      const firstCallSignal = mockFetch.mock.calls[0][1].signal;
      expect(firstCallSignal.aborted).toBe(true);

      // Second request resolves first
      resolveSecond({
        ok: true,
        json: async () => ({ data: '<option value="ev2">Event 2</option>' }),
      });
      await p2;

      const eventsEl = document.querySelector('#events');
      expect(eventsEl.innerHTML).toBe('<option value="ev2">Event 2</option>');

      // First (superseded) request resolves later
      resolveFirst({
        ok: true,
        json: async () => ({ data: '<option value="ev1">Event 1</option>' }),
      });
      await p1;

      // Crucial: #events must still contain Event 2, NOT overwritten by Event 1!
      expect(eventsEl.innerHTML).toBe('<option value="ev2">Event 2</option>');
    });

    it('ignores superseded earlier error response when later response succeeds', async () => {
      let rejectFirst;
      const firstPromise = new Promise((_, reject) => {
        rejectFirst = reject;
      });

      let resolveSecond;
      const secondPromise = new Promise((resolve) => {
        resolveSecond = resolve;
      });

      mockFetch
        .mockReturnValueOnce(firstPromise)
        .mockReturnValueOnce(secondPromise);

      const p1 = getEventDropdown(1);
      const p2 = getEventDropdown(2);

      resolveSecond({
        ok: true,
        json: async () => ({ data: '<option value="ev2">Event 2</option>' }),
      });
      await p2;

      const eventsEl = document.querySelector('#events');
      expect(eventsEl.innerHTML).toBe('<option value="ev2">Event 2</option>');
      expect(eventsEl.classList.contains('message-error')).toBe(false);

      // First request fails with network error
      rejectFirst(new Error('Network error on request 1'));
      await p1;

      expect(eventsEl.innerHTML).toBe('<option value="ev2">Event 2</option>');
      expect(eventsEl.classList.contains('message-error')).toBe(false);
    });

    it('cancels and invalidates pending descendant requests when parent dropdown changes', async () => {
      let resolveLeagues;
      const leaguesPromise = new Promise((resolve) => {
        resolveLeagues = resolve;
      });

      let resolveEvents;
      const eventsPromise = new Promise((resolve) => {
        resolveEvents = resolve;
      });

      mockFetch
        .mockReturnValueOnce(leaguesPromise)
        .mockReturnValueOnce(eventsPromise);

      // 1. User was viewing an event and requested league dropdown
      const pLeague = getLeagueDropdown(10);
      expect(mockFetch).toHaveBeenCalledTimes(1);
      const leagueSignal = mockFetch.mock.calls[0][1].signal;
      expect(leagueSignal.aborted).toBe(false);

      // 2. User suddenly changes competition, triggering event dropdown
      const pEvent = getEventDropdown(5);
      expect(mockFetch).toHaveBeenCalledTimes(2);

      // The pending descendant league request must be aborted
      expect(leagueSignal.aborted).toBe(true);
      const leaguesEl = document.querySelector('#leagues');
      const seasonsEl = document.querySelector('#seasons');
      expect(leaguesEl.style.display).toBe('none');
      expect(seasonsEl.style.display).toBe('none');

      // 3. Late league response arrives
      resolveLeagues({
        ok: true,
        json: async () => ({ data: '<option value="stale">Stale League</option>' }),
      });
      await pLeague;

      // Crucial: descendant element must NOT be populated and must NOT be un-hidden!
      expect(leaguesEl.innerHTML).toBe('');
      expect(leaguesEl.style.display).toBe('none');

      // 4. Event response arrives
      resolveEvents({
        ok: true,
        json: async () => ({ data: '<option value="ev5">Event 5</option>' }),
      });
      await pEvent;

      const eventsEl = document.querySelector('#events');
      expect(eventsEl.innerHTML).toBe('<option value="ev5">Event 5</option>');
      expect(eventsEl.style.display).toBe('');
      // Downstream dropdown remains hidden
      expect(leaguesEl.style.display).toBe('none');
    });

    it('invalidates pending seasons and matches when league dropdown is re-triggered', async () => {
      let resolveSeasons;
      const seasonsPromise = new Promise((resolve) => {
        resolveSeasons = resolve;
      });

      let resolveLeagues;
      const leaguesPromise = new Promise((resolve) => {
        resolveLeagues = resolve;
      });

      mockFetch
        .mockReturnValueOnce(seasonsPromise)
        .mockReturnValueOnce(leaguesPromise);

      // Start pending season dropdown request
      const pSeason = getSeasonDropdown(20);
      const seasonSignal = mockFetch.mock.calls[0][1].signal;
      expect(seasonSignal.aborted).toBe(false);

      // Change event, triggering league dropdown (parent of seasons)
      const pLeague = getLeagueDropdown(15);
      expect(seasonSignal.aborted).toBe(true);

      const seasonsEl = document.querySelector('#seasons');
      expect(seasonsEl.style.display).toBe('none');

      resolveSeasons({
        ok: true,
        json: async () => ({ data: '<option value="s1">Stale Season</option>' }),
      });
      await pSeason;

      expect(seasonsEl.innerHTML).toBe('');
      expect(seasonsEl.style.display).toBe('none');

      resolveLeagues({
        ok: true,
        json: async () => ({ data: '<option value="l1">League 1</option>' }),
      });
      await pLeague;

      const leaguesEl = document.querySelector('#leagues');
      expect(leaguesEl.innerHTML).toBe('<option value="l1">League 1</option>');
      expect(leaguesEl.style.display).toBe('');
      expect(seasonsEl.style.display).toBe('none');
    });
  });
});
