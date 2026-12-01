/**
 * Tests for admin team form autocomplete: player details lookup, native dropdown, and field population.
 */
import {
  getPlayerDetails,
  attachNativeAutocomplete,
  safeAutocomplete,
  whenAutocompleteReady,
  initTeamAutocomplete,
  handlePlayer1Select,
  handlePlayer1Clear,
  handlePlayer2Select,
  handlePlayer2Clear,
  handleCaptainSelect,
  handleCaptainClear,
  handleSecretarySelect,
  handleSecretaryClear,
} from '../../../src/js/features/teams/team-autocomplete.js';
import { getPlayerDetails as sharedGetPlayerDetails } from '../../../src/js/utils/player-utils.js';
import {
  attachNativeAutocomplete as sharedAttachNative,
  safeAutocomplete as sharedSafeAutocomplete,
  whenAutocompleteReady as sharedWhenReady,
} from '../../../src/js/features/autocomplete/autocomplete-helpers.js';

describe('Admin feature: team-autocomplete', () => {
  let container;
  let mockFetch;

  const controllerFor = (selector) => {
    const el = container.querySelector(selector);
    return el ? el._autocompleteController : undefined;
  };

  const mockFetchSuccess = (data) => {
    mockFetch.mockResolvedValue({
      ok: true,
      json: async () => ({ success: true, data }),
    });
  };

  const mockFetchError = (status = 500) => {
    mockFetch.mockResolvedValue({
      ok: false,
      status,
      json: async () => ({ success: false, data: 'Error' }),
    });
  };

  beforeEach(() => {
    window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'test-nonce-123' };
    mockFetch = jest.fn();
    global.fetch = mockFetch;
    window.alert = jest.fn();

    container = document.createElement('div');
    document.body.appendChild(container);
  });

  afterEach(() => {
    document.body.removeChild(container);
    delete global.fetch;
    jest.clearAllMocks();
  });

  describe('helper reuse and legacy exports', () => {
    it('provides getPlayerDetails wrapper that delegates to player-utils with error notification', async () => {
      mockFetchSuccess([{ playerId: 1, value: 'Test' }]);
      const result = await getPlayerDetails('name', 'Test');
      expect(result).toEqual([{ playerId: 1, value: 'Test' }]);
    });

    it('re-exports shared autocomplete helpers from autocomplete-helpers', () => {
      expect(attachNativeAutocomplete).toBe(sharedAttachNative);
      expect(safeAutocomplete).toBe(sharedSafeAutocomplete);
      expect(whenAutocompleteReady).toBe(sharedWhenReady);
    });
  });

  describe('getPlayerDetails', () => {
    it('posts name, club, nonce and action via fetch asynchronously', async () => {
      mockFetchSuccess([]);
      await getPlayerDetails('name', 'Smith', 4);

      expect(mockFetch).toHaveBeenCalledTimes(1);
      const [url, opts] = mockFetch.mock.calls[0];
      expect(url).toBe('/wp-admin/admin-ajax.php');
      expect(opts.method).toBe('POST');
      expect(opts.headers['Content-Type']).toBe('application/x-www-form-urlencoded; charset=UTF-8');

      const body = new URLSearchParams(opts.body);
      expect(body.get('type')).toBe('name');
      expect(body.get('name')).toBe('Smith');
      expect(body.get('club')).toBe('4');
      expect(body.get('security')).toBe('test-nonce-123');
      expect(body.get('action')).toBe('racketmanager_get_player_details');
    });

    it('defaults club to omitted when not supplied or null', async () => {
      mockFetchSuccess([]);
      await getPlayerDetails('name', 'Smith');

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(body.get('club')).toBeNull();
    });

    it('parses JSON string payloads into an array', async () => {
      mockFetchSuccess('[{"value":"Jo Bloggs","playerId":7}]');
      const result = await getPlayerDetails('name', 'Jo');
      expect(result).toEqual([{ value: 'Jo Bloggs', playerId: 7 }]);
    });

    it('returns object payloads unchanged', async () => {
      mockFetchSuccess([{ value: 'Sam Smith', playerId: 8 }]);
      const result = await getPlayerDetails('name', 'Sam');
      expect(result).toEqual([{ value: 'Sam Smith', playerId: 8 }]);
    });

    it('returns empty array when a JSON string cannot be parsed', async () => {
      const consoleSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
      mockFetchSuccess('not json');
      const result = await getPlayerDetails('name', 'Bad');
      expect(result).toEqual([]);
      expect(consoleSpy).toHaveBeenCalledWith('Error parsing player data:', expect.any(Error));
      consoleSpy.mockRestore();
    });

    it('returns empty array when fetch is undefined', async () => {
      delete global.fetch;
      const result = await getPlayerDetails('name', 'Smith');
      expect(result).toEqual([]);
    });

    it('handles response when data or data.data is undefined', async () => {
      mockFetch.mockResolvedValue({
        ok: true,
        json: async () => ({}),
      });
      const result = await getPlayerDetails('name', 'Smith');
      expect(result).toEqual([]);
    });

    it('handles HTTP error response, alerts, and returns empty array', async () => {
      const consoleSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
      mockFetchError(500);
      const result = await getPlayerDetails('name', 'Smith');
      expect(result).toEqual([]);
      expect(window.alert).toHaveBeenCalledWith('Ajax error on getting player');
      expect(consoleSpy).toHaveBeenCalledWith('Player lookup error:', undefined);
      consoleSpy.mockRestore();
    });

    it('handles network rejection, alerts, and returns empty array', async () => {
      const consoleSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
      mockFetch.mockRejectedValue(new Error('Network failure'));
      const result = await getPlayerDetails('name', 'Smith');
      expect(result).toEqual([]);
      expect(window.alert).toHaveBeenCalledWith('Ajax error on getting player');
      expect(consoleSpy).toHaveBeenCalledWith('Player lookup error:', 'Network failure');
      consoleSpy.mockRestore();
    });

    it('does not alert when a successful lookup returns no matches', async () => {
      mockFetchSuccess('[]');
      const result = await getPlayerDetails('name', 'Nobody');
      expect(result).toEqual([]);
      expect(window.alert).not.toHaveBeenCalled();
    });

    it('handles AbortError quietly without alert or error log', async () => {
      const consoleSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
      const abortError = new Error('Aborted');
      abortError.name = 'AbortError';
      mockFetch.mockRejectedValue(abortError);

      const result = await getPlayerDetails('name', 'Smith');
      expect(result).toEqual([]);
      expect(window.alert).not.toHaveBeenCalled();
      expect(consoleSpy).not.toHaveBeenCalled();
      consoleSpy.mockRestore();
    });
  });

  describe('attachNativeAutocomplete controller & accessibility', () => {
    it('sets aria and role attributes on input and attaches dropdown menu', () => {
      container.innerHTML = `<input id="testInput">`;
      const input = container.querySelector('#testInput');
      const source = jest.fn();

      attachNativeAutocomplete(input, { source });

      expect(input.getAttribute('role')).toBe('combobox');
      expect(input.getAttribute('aria-autocomplete')).toBe('list');
      expect(input.getAttribute('aria-expanded')).toBe('false');
      expect(input.getAttribute('aria-controls')).toBe('testInput-dropdown');
      expect(input.getAttribute('autocomplete')).toBe('off');

      const menu = container.querySelector('#testInput-dropdown');
      expect(menu).not.toBeNull();
      expect(menu.getAttribute('role')).toBe('listbox');
      expect(menu.classList.contains('dropdown-menu')).toBe(true);
    });

    it('renders suggestions and handles click selection', async () => {
      container.innerHTML = `<input id="testInput">`;
      const input = container.querySelector('#testInput');
      const onSelect = jest.fn();
      const items = [
        { label: 'Player One', playerId: 1 },
        { label: 'Player Two', playerId: 2 },
      ];

      attachNativeAutocomplete(input, {
        minLength: 2,
        source: async () => items,
        onSelect,
      });

      input.value = 'Pl';
      input.dispatchEvent(new Event('input'));
      await Promise.resolve();

      const menu = container.querySelector('#testInput-dropdown');
      expect(menu.classList.contains('show')).toBe(true);
      expect(input.getAttribute('aria-expanded')).toBe('true');

      const options = menu.querySelectorAll('li');
      expect(options.length).toBe(2);
      expect(options[0].textContent).toBe('Player One');
      expect(options[1].textContent).toBe('Player Two');

      options[1].dispatchEvent(new MouseEvent('click', { bubbles: true }));

      expect(input.value).toBe('Player Two');
      expect(onSelect).toHaveBeenCalledWith(items[1]);
      expect(menu.classList.contains('show')).toBe(false);
      expect(input.getAttribute('aria-expanded')).toBe('false');
    });

    it('supports keyboard navigation (ArrowDown, ArrowUp, Enter, Escape)', async () => {
      container.innerHTML = `<input id="testInput">`;
      const input = container.querySelector('#testInput');
      const onSelect = jest.fn();
      const items = [
        { label: 'Option A', id: 1 },
        { label: 'Option B', id: 2 },
      ];

      attachNativeAutocomplete(input, {
        source: async () => items,
        onSelect,
      });

      input.value = 'Op';
      input.dispatchEvent(new Event('input'));
      await Promise.resolve();

      const menu = container.querySelector('#testInput-dropdown');
      const optA = menu.querySelector('#testInput-dropdown-opt-0');
      const optB = menu.querySelector('#testInput-dropdown-opt-1');

      // ArrowDown -> highlights first option
      input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
      expect(optA.classList.contains('active')).toBe(true);
      expect(optA.getAttribute('aria-selected')).toBe('true');
      expect(input.getAttribute('aria-activedescendant')).toBe(optA.id);

      // ArrowDown -> highlights second option
      input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
      expect(optA.classList.contains('active')).toBe(false);
      expect(optB.classList.contains('active')).toBe(true);
      expect(input.getAttribute('aria-activedescendant')).toBe(optB.id);

      // ArrowUp -> back to first option
      input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowUp', bubbles: true }));
      expect(optA.classList.contains('active')).toBe(true);
      expect(optB.classList.contains('active')).toBe(false);

      // Enter -> selects first option
      input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
      expect(input.value).toBe('Option A');
      expect(onSelect).toHaveBeenCalledWith(items[0]);
      expect(menu.classList.contains('show')).toBe(false);

      // Reopen and test Escape
      input.value = 'Op';
      input.dispatchEvent(new Event('input'));
      await Promise.resolve();
      expect(menu.classList.contains('show')).toBe(true);

      input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
      expect(menu.classList.contains('show')).toBe(false);
    });

    it('ignores stale responses when a newer request completes first (race safety)', async () => {
      container.innerHTML = `<input id="testInput">`;
      const input = container.querySelector('#testInput');

      let resolveFirst;
      const firstPromise = new Promise((resolve) => {
        resolveFirst = resolve;
      });

      const source = jest.fn()
        .mockReturnValueOnce(firstPromise)
        .mockResolvedValueOnce([{ label: 'Fast Result', id: 2 }]);

      attachNativeAutocomplete(input, { source });

      // First query (slow)
      input.value = 'Sl';
      input.dispatchEvent(new Event('input'));

      // Second query (fast)
      input.value = 'Fast';
      input.dispatchEvent(new Event('input'));
      await Promise.resolve();

      const menu = container.querySelector('#testInput-dropdown');
      expect(menu.textContent).toContain('Fast Result');

      // First slow query completes afterwards
      resolveFirst([{ label: 'Slow Stale Result', id: 1 }]);
      await Promise.resolve();

      // Slow result must be discarded
      expect(menu.textContent).not.toContain('Slow Stale Result');
      expect(menu.textContent).toContain('Fast Result');
    });

    it('closes menu on document click outside input and menu', async () => {
      container.innerHTML = `<input id="testInput"><div id="outside">Outside</div>`;
      const input = container.querySelector('#testInput');

      attachNativeAutocomplete(input, {
        source: async () => [{ label: 'Item 1' }],
      });

      input.value = 'It';
      input.dispatchEvent(new Event('input'));
      await Promise.resolve();

      const menu = container.querySelector('#testInput-dropdown');
      expect(menu.classList.contains('show')).toBe(true);

      container.querySelector('#outside').dispatchEvent(new MouseEvent('click', { bubbles: true }));
      expect(menu.classList.contains('show')).toBe(false);
    });

    it('closes menu and does not search when input length is less than minLength', async () => {
      container.innerHTML = `<input id="testInput">`;
      const input = container.querySelector('#testInput');
      const source = jest.fn().mockResolvedValue([{ label: 'Result' }]);

      attachNativeAutocomplete(input, { minLength: 2, source });

      input.value = 'A';
      input.dispatchEvent(new Event('input'));
      await Promise.resolve();

      expect(source).not.toHaveBeenCalled();
      const menu = container.querySelector('#testInput-dropdown');
      expect(menu.classList.contains('show')).toBe(false);
    });

    it('sets position relative on static parent element for dropdown positioning', () => {
      container.innerHTML = `<div class="input" style="position: static;"><input id="testInput"></div>`;
      const input = container.querySelector('#testInput');
      const parent = container.querySelector('.input');

      attachNativeAutocomplete(input, { source: jest.fn() });

      expect(parent.style.position).toBe('relative');
    });

    it('invokes onSelect exactly once when mousedown is followed by click on an option', async () => {
      container.innerHTML = `<input id="testInput">`;
      const input = container.querySelector('#testInput');
      const onSelect = jest.fn();
      const item = { label: 'Click Target', id: 99 };

      attachNativeAutocomplete(input, {
        source: async () => [item],
        onSelect,
      });

      input.value = 'Cli';
      input.dispatchEvent(new Event('input'));
      await Promise.resolve();

      const menu = container.querySelector('#testInput-dropdown');
      const option = menu.querySelector('li');
      expect(option).not.toBeNull();

      option.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));
      option.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));

      expect(onSelect).toHaveBeenCalledTimes(1);
      expect(onSelect).toHaveBeenCalledWith(item);
    });

    it('clears unselected free text on blur and calls onClear when no item was selected', () => {
      container.innerHTML = `<input id="testInput">`;
      const input = container.querySelector('#testInput');
      const onClear = jest.fn();

      attachNativeAutocomplete(input, { source: jest.fn(), onClear });

      input.dispatchEvent(new Event('focus'));
      input.value = 'Unselected Text';
      input.dispatchEvent(new Event('blur'));

      expect(input.value).toBe('');
      expect(onClear).toHaveBeenCalledTimes(1);
    });

    it('clears input on blur when a pre-filled value was edited without selecting', () => {
      container.innerHTML = `<input id="testInput" value="Server Player">`;
      const input = container.querySelector('#testInput');
      const onClear = jest.fn();

      attachNativeAutocomplete(input, { source: jest.fn(), onClear });

      input.dispatchEvent(new Event('focus'));
      input.value = 'Server Player Edited';
      input.dispatchEvent(new Event('blur'));

      expect(input.value).toBe('');
      expect(onClear).toHaveBeenCalledTimes(1);
    });

    it('does not invoke onClear when tabbing through an unchanged empty input', () => {
      container.innerHTML = `<input id="testInput" value="">`;
      const input = container.querySelector('#testInput');
      const onClear = jest.fn();

      attachNativeAutocomplete(input, { source: jest.fn(), onClear });

      input.dispatchEvent(new Event('focus'));
      input.dispatchEvent(new Event('blur'));

      expect(input.value).toBe('');
      expect(onClear).not.toHaveBeenCalled();
    });

    it('does not invoke onClear when tabbing through an unchanged pre-filled input', () => {
      container.innerHTML = `<input id="testInput" value="Pre-filled Name">`;
      const input = container.querySelector('#testInput');
      const onClear = jest.fn();

      attachNativeAutocomplete(input, { source: jest.fn(), onClear });

      input.dispatchEvent(new Event('focus'));
      input.dispatchEvent(new Event('blur'));

      expect(input.value).toBe('Pre-filled Name');
      expect(onClear).not.toHaveBeenCalled();
    });

    it('cancels pending search on blur and does not open menu when response arrives', async () => {
      container.innerHTML = `<input id="testInput">`;
      const input = container.querySelector('#testInput');

      let resolveQuery;
      const queryPromise = new Promise((resolve) => {
        resolveQuery = resolve;
      });

      attachNativeAutocomplete(input, {
        source: () => queryPromise,
      });

      input.value = 'Slow';
      input.dispatchEvent(new Event('input'));

      // User blurs before query finishes
      input.dispatchEvent(new Event('blur'));

      // Now query finishes
      resolveQuery([{ label: 'Should Not Show', id: 1 }]);
      await Promise.resolve();

      const menu = container.querySelector('#testInput-dropdown');
      expect(menu.classList.contains('show')).toBe(false);
      expect(menu.children.length).toBe(0);
    });

    it('cancels pending search on selection and does not reopen menu when response arrives', async () => {
      container.innerHTML = `<input id="testInput">`;
      const input = container.querySelector('#testInput');

      let resolveSlowQuery;
      const slowPromise = new Promise((resolve) => {
        resolveSlowQuery = resolve;
      });

      let callCount = 0;
      const source = jest.fn().mockImplementation(() => {
        callCount++;
        if (callCount === 1) {
          return Promise.resolve([{ label: 'Choice 1', id: 1 }]);
        }
        return slowPromise;
      });

      const ctrl = attachNativeAutocomplete(input, { source });

      // First query opens menu with Choice 1
      input.value = 'Ch';
      input.dispatchEvent(new Event('input'));
      await Promise.resolve();

      const menu = container.querySelector('#testInput-dropdown');
      expect(menu.classList.contains('show')).toBe(true);

      // User types more: starts slow query
      input.value = 'Cho';
      input.dispatchEvent(new Event('input'));

      // User clicks Choice 1 from first list before slow query finishes
      ctrl.selectItem({ label: 'Choice 1', id: 1 });
      expect(input.value).toBe('Choice 1');
      expect(menu.classList.contains('show')).toBe(false);

      // Now slow query finishes
      resolveSlowQuery([{ label: 'Choice 2', id: 2 }]);
      await Promise.resolve();

      // Menu must remain closed and not reopen
      expect(menu.classList.contains('show')).toBe(false);
    });
  });

  describe('initTeamAutocomplete', () => {
    it('does not initialise anything when the team form inputs are absent', () => {
      initTeamAutocomplete();
      expect(container.querySelectorAll('.dropdown-menu').length).toBe(0);
    });

    it('initialises autocomplete on all four player and captain inputs when present', () => {
      container.innerHTML = `
        <input id="teamPlayer1"><input id="teamPlayer2"><input id="captain"><input id="match_secretary_name">
      `;
      initTeamAutocomplete();

      expect(container.querySelector('#teamPlayer1-dropdown')).not.toBeNull();
      expect(container.querySelector('#teamPlayer2-dropdown')).not.toBeNull();
      expect(container.querySelector('#captain-dropdown')).not.toBeNull();
      expect(container.querySelector('#match_secretary_name-dropdown')).not.toBeNull();
    });

    it('player 1 source sends a lookup without club restriction', async () => {
      container.innerHTML = `<input id="teamPlayer1">`;
      initTeamAutocomplete();

      mockFetchSuccess([]);
      const input = container.querySelector('#teamPlayer1');
      input.value = 'Jo';
      input.dispatchEvent(new Event('input'));
      await Promise.resolve();
      await Promise.resolve();

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(body.get('type')).toBe('name');
      expect(body.get('name')).toBe('Jo');
      expect(body.get('club')).toBeNull();
    });

    it('populates player 1 hidden fields on select', () => {
      container.innerHTML = `
        <input id="teamPlayer1"><input id="teamPlayerId1"><input id="clubId">
        <input id="captain"><input id="captainId"><input id="contactno"><input id="contactemail">
      `;
      initTeamAutocomplete();

      const ctrl = controllerFor('#teamPlayer1');
      ctrl.selectItem({
        playerId: 7,
        club_id: 3,
        value: 'Jo Bloggs',
        contactno: '0123456',
        user_email: 'jo@example.com',
      });

      expect(container.querySelector('#teamPlayer1').value).toBe('Jo Bloggs');
      expect(container.querySelector('#teamPlayerId1').value).toBe('7');
      expect(container.querySelector('#clubId').value).toBe('3');
      expect(container.querySelector('#captain').value).toBe('Jo Bloggs');
      expect(container.querySelector('#captainId').value).toBe('7');
      expect(container.querySelector('#contactno').value).toBe('0123456');
      expect(container.querySelector('#contactemail').value).toBe('jo@example.com');
    });

    it('builds the team name from both players on select', () => {
      container.innerHTML = `
        <input id="teamPlayer1"><input id="teamPlayer2" value="Sam Smith">
        <input id="team"><input id="teamPlayerId1"><input id="captain"><input id="captainId">
        <input id="clubId"><input id="contactno"><input id="contactemail">
      `;
      initTeamAutocomplete();

      const ctrl = controllerFor('#teamPlayer1');
      ctrl.selectItem({ playerId: 7, club_id: 3, value: 'Jo Bloggs', contactno: '', user_email: '' });

      expect(container.querySelector('#team').value).toBe('Jo Bloggs / Sam Smith');
      expect(container.querySelector('#teamPlayerId1').value).toBe('7');
    });

    it('uses only player 1 name for the team when player 2 is empty', () => {
      container.innerHTML = `
        <input id="teamPlayer1"><input id="teamPlayer2" value="">
        <input id="team"><input id="teamPlayerId1"><input id="captain"><input id="captainId">
        <input id="clubId"><input id="contactno"><input id="contactemail">
      `;
      initTeamAutocomplete();

      const ctrl = controllerFor('#teamPlayer1');
      ctrl.selectItem({ playerId: 7, club_id: 3, value: 'Jo Bloggs', contactno: '', user_email: '' });

      expect(container.querySelector('#team').value).toBe('Jo Bloggs');
    });

    it('clears dependent fields on empty blur when player 1 is cleared', () => {
      container.innerHTML = `
        <input id="teamPlayer1" value="Jo"><input id="teamPlayerId1" value="7"><input id="clubId" value="3">
        <input id="captain" value="Jo"><input id="captainId" value="7"><input id="contactno" value="0123">
        <input id="contactemail" value="jo@example.com"><input id="team" value="Jo">
      `;
      initTeamAutocomplete();

      const input = container.querySelector('#teamPlayer1');
      input.value = '';
      input.dispatchEvent(new Event('blur'));

      expect(input.value).toBe('');
      for (const id of ['teamPlayerId1', 'clubId', 'captain', 'captainId', 'contactno', 'contactemail', 'team']) {
        expect(container.querySelector(`#${id}`).value).toBe('');
      }
    });

    it('clears dependent fields on blur when typed name does not match selected label', () => {
      container.innerHTML = `
        <input id="teamPlayer1"><input id="teamPlayerId1"><input id="clubId">
        <input id="captain"><input id="captainId"><input id="contactno"><input id="contactemail"><input id="team">
      `;
      initTeamAutocomplete();

      const input = container.querySelector('#teamPlayer1');
      const ctrl = controllerFor('#teamPlayer1');
      ctrl.selectItem({ playerId: 7, club_id: 3, value: 'Jo Bloggs' });

      expect(input.value).toBe('Jo Bloggs');
      expect(container.querySelector('#teamPlayerId1').value).toBe('7');

      // User alters typed name to an unselected value and blurs
      input.value = 'Unknown Player';
      input.dispatchEvent(new Event('blur'));

      expect(input.value).toBe('');
      expect(container.querySelector('#teamPlayerId1').value).toBe('');
      expect(container.querySelector('#clubId').value).toBe('');
      expect(container.querySelector('#captain').value).toBe('');
      expect(container.querySelector('#team').value).toBe('');
    });

    it('teamPlayer1 lookup queries player details, selects via menu item click, and populates player 1 and captain fields', async () => {
      container.innerHTML = `
        <input id="teamPlayer1"><input id="teamPlayerId1"><input id="clubId">
        <input id="captain"><input id="captainId"><input id="contactno"><input id="contactemail"><input id="team">
      `;
      initTeamAutocomplete();

      mockFetchSuccess([{
        playerId: 7,
        club_id: 3,
        value: 'Jo Bloggs',
        contactno: '0123456789',
        user_email: 'jo@example.com',
      }]);

      const input = container.querySelector('#teamPlayer1');
      input.value = 'Jo';
      input.dispatchEvent(new Event('input'));
      await new Promise((resolve) => setTimeout(resolve, 0));

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(body.get('type')).toBe('name');
      expect(body.get('name')).toBe('Jo');
      expect(body.get('club')).toBeNull();

      const menu = container.querySelector('#teamPlayer1-dropdown');
      expect(menu).not.toBeNull();
      expect(menu.classList.contains('show')).toBe(true);
      expect(menu.children).toHaveLength(1);

      // Select via menu item click
      menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));

      expect(input.value).toBe('Jo Bloggs');
      expect(container.querySelector('#teamPlayerId1').value).toBe('7');
      expect(container.querySelector('#clubId').value).toBe('3');
      expect(container.querySelector('#captain').value).toBe('Jo Bloggs');
      expect(container.querySelector('#captainId').value).toBe('7');
      expect(container.querySelector('#contactno').value).toBe('0123456789');
      expect(container.querySelector('#contactemail').value).toBe('jo@example.com');
      expect(container.querySelector('#team').value).toBe('Jo Bloggs');
      expect(menu.classList.contains('show')).toBe(false);
    });

    it('captain lookup queries within selected club, selects via menu item click, and clears on blur with unmatched text', async () => {
      container.innerHTML = `
        <input id="captain"><input id="captainId"><input id="clubId" value="3">
        <input id="contactno"><input id="contactemail">
      `;
      initTeamAutocomplete();

      mockFetchSuccess([{
        playerId: 9,
        value: 'Ann Lee',
        contactno: '0777',
        user_email: 'ann@example.com',
      }]);

      const input = container.querySelector('#captain');
      input.value = 'Ann';
      input.dispatchEvent(new Event('input'));
      await new Promise((resolve) => setTimeout(resolve, 0));

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(body.get('type')).toBe('name');
      expect(body.get('name')).toBe('Ann');
      expect(body.get('club')).toBe('3');
      expect(body.get('action')).toBe('racketmanager_get_player_details');

      const menu = container.querySelector('#captain-dropdown');
      expect(menu).not.toBeNull();
      expect(menu.classList.contains('show')).toBe(true);
      expect(menu.children).toHaveLength(1);

      // Select via menu item click
      menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));

      expect(input.value).toBe('Ann Lee');
      expect(container.querySelector('#captainId').value).toBe('9');
      expect(container.querySelector('#contactno').value).toBe('0777');
      expect(container.querySelector('#contactemail').value).toBe('ann@example.com');
      expect(menu.classList.contains('show')).toBe(false);

      // Blur with unmatched text clears captain fields
      input.dispatchEvent(new Event('focus'));
      input.value = 'Different Name';
      input.dispatchEvent(new Event('blur'));

      expect(input.value).toBe('');
      expect(container.querySelector('#captainId').value).toBe('');
      expect(container.querySelector('#contactno').value).toBe('');
      expect(container.querySelector('#contactemail').value).toBe('');
    });

    it('captain source queries with null club when clubId is missing or empty', async () => {
      container.innerHTML = `<input id="captain"><input id="clubId" value="">`;
      initTeamAutocomplete();

      mockFetchSuccess([]);
      const input = container.querySelector('#captain');
      input.value = 'Cap';
      input.dispatchEvent(new Event('input'));
      await Promise.resolve();
      await Promise.resolve();

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(body.get('club')).toBeNull();
    });

    it('match secretary lookup queries with club_id, selects via menu item click, and clears on blur with unmatched text', async () => {
      container.innerHTML = `
        <input id="match_secretary_name"><input id="club_id" value="9">
        <input id="match_secretary"><input id="match_secretary_contact_no"><input id="match_secretary_email">
      `;
      initTeamAutocomplete();

      mockFetchSuccess([{
        value: 'Sam Jones',
        playerId: 5,
        contactno: '0777',
        user_email: 'sam@example.com',
      }]);

      const input = container.querySelector('#match_secretary_name');
      input.value = 'Sam';
      input.dispatchEvent(new Event('input'));
      await new Promise((resolve) => setTimeout(resolve, 0));

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(body.get('type')).toBe('name');
      expect(body.get('name')).toBe('Sam');
      expect(body.get('club')).toBe('9');

      const menu = container.querySelector('#match_secretary_name-dropdown');
      expect(menu).not.toBeNull();
      expect(menu.classList.contains('show')).toBe(true);
      expect(menu.children).toHaveLength(1);

      // Select via menu item click
      menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));

      expect(input.value).toBe('Sam Jones');
      expect(container.querySelector('#match_secretary').value).toBe('5');
      expect(container.querySelector('#match_secretary_contact_no').value).toBe('0777');
      expect(container.querySelector('#match_secretary_email').value).toBe('sam@example.com');
      expect(menu.classList.contains('show')).toBe(false);

      // Blur with unmatched text clears secretary fields
      input.dispatchEvent(new Event('focus'));
      input.value = 'Different Sec';
      input.dispatchEvent(new Event('blur'));

      expect(input.value).toBe('');
      expect(container.querySelector('#match_secretary').value).toBe('');
      expect(container.querySelector('#match_secretary_contact_no').value).toBe('');
      expect(container.querySelector('#match_secretary_email').value).toBe('');
    });

    it('match_secretary_name source queries with null club when club_id input is missing or empty', async () => {
      container.innerHTML = `<input id="match_secretary_name"><input id="club_id" value="">`;
      initTeamAutocomplete();

      mockFetchSuccess([]);
      const input = container.querySelector('#match_secretary_name');
      input.value = 'Sec';
      input.dispatchEvent(new Event('input'));
      await Promise.resolve();
      await Promise.resolve();

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(body.get('club')).toBeNull();
    });

    it('teamPlayer2 source queries player details with null club', async () => {
      container.innerHTML = `<input id="teamPlayer2">`;
      initTeamAutocomplete();

      mockFetchSuccess([]);
      const input = container.querySelector('#teamPlayer2');
      input.value = 'Bob';
      input.dispatchEvent(new Event('input'));
      await Promise.resolve();
      await Promise.resolve();

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(body.get('name')).toBe('Bob');
      expect(body.get('club')).toBeNull();
    });

    it('teamPlayer2 select populates teamPlayerId2 and team name', () => {
      container.innerHTML = `
        <input id="teamPlayer1" value="Alice"><input id="teamPlayer2">
        <input id="teamPlayerId2"><input id="team">
      `;
      initTeamAutocomplete();

      const ctrl = controllerFor('#teamPlayer2');
      ctrl.selectItem({ value: 'Bob', playerId: 22 });

      expect(container.querySelector('#teamPlayer2').value).toBe('Bob');
      expect(container.querySelector('#teamPlayerId2').value).toBe('22');
      expect(container.querySelector('#team').value).toBe('Alice / Bob');
    });

    it('teamPlayer2 empty blur clears team and teamPlayerId2', () => {
      container.innerHTML = `
        <input id="teamPlayer2" value="Bob"><input id="teamPlayerId2" value="22"><input id="team" value="Alice / Bob">
      `;
      initTeamAutocomplete();

      const input = container.querySelector('#teamPlayer2');
      input.value = '';
      input.dispatchEvent(new Event('blur'));

      expect(input.value).toBe('');
      expect(container.querySelector('#teamPlayerId2').value).toBe('');
      expect(container.querySelector('#team').value).toBe('');
    });

    it('handles teamPlayer2 selection when teamPlayer1 element is absent or empty', () => {
      container.innerHTML = `<input id="teamPlayer2"><input id="teamPlayerId2"><input id="team">`;
      initTeamAutocomplete();

      const ctrl = controllerFor('#teamPlayer2');
      ctrl.selectItem({ value: 'Bob', playerId: 22 });

      expect(container.querySelector('#team').value).toBe(' / Bob');
    });

    it('handles null and undefined values and missing DOM elements in setVal gracefully', () => {
      container.innerHTML = `
        <input id="teamPlayer1"><input id="captain"><input id="contactno" value="123"><input id="contactemail" value="a@b.c">
      `;
      initTeamAutocomplete();

      const ctrl = controllerFor('#teamPlayer1');
      expect(() => {
        ctrl.selectItem({ playerId: 1, club_id: null, value: 'Jo', contactno: undefined, user_email: null });
      }).not.toThrow();

      expect(container.querySelector('#captain').value).toBe('Jo');
      expect(container.querySelector('#contactno').value).toBe('');
      expect(container.querySelector('#contactemail').value).toBe('');
    });

    it('does not wipe captain or contact info when tabbing through an unchanged empty teamPlayer1 input', () => {
      container.innerHTML = `
        <input id="teamPlayer1" value=""><input id="teamPlayerId1" value="">
        <input id="captain" value="Existing Captain"><input id="captainId" value="44">
        <input id="contactno" value="07111222333"><input id="contactemail" value="capt@example.com">
      `;
      initTeamAutocomplete();

      const player1 = container.querySelector('#teamPlayer1');
      player1.dispatchEvent(new Event('focus'));
      player1.dispatchEvent(new Event('blur'));

      expect(player1.value).toBe('');
      expect(container.querySelector('#captain').value).toBe('Existing Captain');
      expect(container.querySelector('#captainId').value).toBe('44');
      expect(container.querySelector('#contactno').value).toBe('07111222333');
      expect(container.querySelector('#contactemail').value).toBe('capt@example.com');
    });

    it('clears captainId and contact info when server-filled captain is edited without selecting', () => {
      container.innerHTML = `
        <input id="captain" value="Server Captain"><input id="captainId" value="99">
        <input id="contactno" value="07888999000"><input id="contactemail" value="server@example.com">
      `;
      initTeamAutocomplete();

      const cap = container.querySelector('#captain');
      cap.dispatchEvent(new Event('focus'));
      cap.value = 'Different Name';
      cap.dispatchEvent(new Event('blur'));

      expect(cap.value).toBe('');
      expect(container.querySelector('#captainId').value).toBe('');
      expect(container.querySelector('#contactno').value).toBe('');
      expect(container.querySelector('#contactemail').value).toBe('');
    });
  });

  describe('selection and clear handler subroutines', () => {
    beforeEach(() => {
      container.innerHTML = `
        <input id="teamPlayer1">
        <input id="teamPlayerId1">
        <input id="teamPlayer2">
        <input id="teamPlayerId2">
        <input id="clubId">
        <input id="captain">
        <input id="captainId">
        <input id="contactno">
        <input id="contactemail">
        <input id="team">
        <input id="match_secretary">
        <input id="match_secretary_name">
        <input id="match_secretary_contact_no">
        <input id="match_secretary_email">
      `;
    });

    it('handlePlayer1Select and handlePlayer1Clear populate and reset player 1 and team fields', () => {
      handlePlayer1Select({
        playerId: '10',
        club_id: '5',
        value: 'Jane Doe',
        contactno: '0123456789',
        user_email: 'jane@example.com',
      });

      expect(container.querySelector('#teamPlayerId1').value).toBe('10');
      expect(container.querySelector('#clubId').value).toBe('5');
      expect(container.querySelector('#captain').value).toBe('Jane Doe');
      expect(container.querySelector('#captainId').value).toBe('10');
      expect(container.querySelector('#contactno').value).toBe('0123456789');
      expect(container.querySelector('#contactemail').value).toBe('jane@example.com');
      expect(container.querySelector('#captain').dataset.selectedLabel).toBe('Jane Doe');

      handlePlayer1Clear();

      expect(container.querySelector('#teamPlayerId1').value).toBe('');
      expect(container.querySelector('#clubId').value).toBe('');
      expect(container.querySelector('#captain').value).toBe('');
      expect(container.querySelector('#captainId').value).toBe('');
      expect(container.querySelector('#contactno').value).toBe('');
      expect(container.querySelector('#contactemail').value).toBe('');
      expect(container.querySelector('#team').value).toBe('');
      expect(container.querySelector('#captain').dataset.selectedLabel).toBeUndefined();
    });

    it('handlePlayer2Select and handlePlayer2Clear update partner and team name', () => {
      container.querySelector('#teamPlayer1').value = 'Jane Doe';
      handlePlayer2Select({ value: 'John Smith', playerId: '11' });

      expect(container.querySelector('#teamPlayerId2').value).toBe('11');
      expect(container.querySelector('#team').value).toBe('Jane Doe / John Smith');

      handlePlayer2Clear();

      expect(container.querySelector('#teamPlayerId2').value).toBe('');
      expect(container.querySelector('#team').value).toBe('');
    });

    it('handleCaptainSelect and handleCaptainClear manage captain contact fields', () => {
      handleCaptainSelect({
        playerId: '20',
        contactno: '0987654321',
        user_email: 'cap@example.com',
      });

      expect(container.querySelector('#captainId').value).toBe('20');
      expect(container.querySelector('#contactno').value).toBe('0987654321');
      expect(container.querySelector('#contactemail').value).toBe('cap@example.com');

      handleCaptainClear();

      expect(container.querySelector('#captainId').value).toBe('');
      expect(container.querySelector('#contactno').value).toBe('');
      expect(container.querySelector('#contactemail').value).toBe('');
    });

    it('handleSecretarySelect and handleSecretaryClear manage match secretary contact fields', () => {
      handleSecretarySelect({
        playerId: '30',
        contactno: '0555666777',
        user_email: 'sec@example.com',
      });

      expect(container.querySelector('#match_secretary').value).toBe('30');
      expect(container.querySelector('#match_secretary_contact_no').value).toBe('0555666777');
      expect(container.querySelector('#match_secretary_email').value).toBe('sec@example.com');

      handleSecretaryClear();

      expect(container.querySelector('#match_secretary').value).toBe('');
      expect(container.querySelector('#match_secretary_contact_no').value).toBe('');
      expect(container.querySelector('#match_secretary_email').value).toBe('');
    });
  });
});
