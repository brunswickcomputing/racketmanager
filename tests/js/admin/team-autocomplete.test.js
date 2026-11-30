/**
 * Tests for admin team form autocomplete: player details lookup, native dropdown, and field population.
 */
import {
  getPlayerDetails,
  attachNativeAutocomplete,
  initTeamAutocomplete,
} from '../../../src/js/admin/features/forms/team-autocomplete.js';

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

  describe('getPlayerDetails', () => {
    it('posts name, club, nonce and action via fetch asynchronously', async () => {
      mockFetchSuccess([]);
      await getPlayerDetails('Smith', 4);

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
      await getPlayerDetails('Smith');

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(body.get('club')).toBeNull();
    });

    it('parses JSON string payloads into an array', async () => {
      mockFetchSuccess('[{"value":"Jo Bloggs","playerId":7}]');
      const result = await getPlayerDetails('Jo');
      expect(result).toEqual([{ value: 'Jo Bloggs', playerId: 7 }]);
    });

    it('returns object payloads unchanged', async () => {
      mockFetchSuccess([{ value: 'Sam Smith', playerId: 8 }]);
      const result = await getPlayerDetails('Sam');
      expect(result).toEqual([{ value: 'Sam Smith', playerId: 8 }]);
    });

    it('returns the raw value when a JSON string cannot be parsed', async () => {
      mockFetchSuccess('not json');
      const result = await getPlayerDetails('Bad');
      expect(result).toBe('not json');
    });

    it('returns null when fetch is undefined', async () => {
      delete global.fetch;
      const result = await getPlayerDetails('Smith');
      expect(result).toBeNull();
    });

    it('handles response when data or data.data is undefined', async () => {
      mockFetch.mockResolvedValue({
        ok: true,
        json: async () => ({}),
      });
      const result = await getPlayerDetails('Smith');
      expect(result).toBeNull();
    });

    it('alerts and returns null on HTTP error response', async () => {
      mockFetchError(500);
      const result = await getPlayerDetails('Smith');
      expect(result).toBeNull();
      expect(window.alert).toHaveBeenCalledWith('Ajax error on getting player');
    });

    it('alerts and returns null on network rejection', async () => {
      mockFetch.mockRejectedValue(new Error('Network failure'));
      const result = await getPlayerDetails('Smith');
      expect(result).toBeNull();
      expect(window.alert).toHaveBeenCalledWith('Ajax error on getting player');
    });

    it('handles AbortError quietly without alert', async () => {
      const abortError = new Error('Aborted');
      abortError.name = 'AbortError';
      mockFetch.mockRejectedValue(abortError);

      const result = await getPlayerDetails('Smith');
      expect(result).toBeNull();
      expect(window.alert).not.toHaveBeenCalled();
    });

    it('does not throw when alert is not a function on request error', async () => {
      delete window.alert;
      mockFetchError(500);
      const result = await getPlayerDetails('Smith');
      expect(result).toBeNull();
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
      const ctrl = controllerFor('#teamPlayer1');
      await ctrl.source('Jo');

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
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

    it('captain lookup searches within the selected club from #clubId', async () => {
      container.innerHTML = `<input id="captain"><input id="clubId" value="3">`;
      initTeamAutocomplete();

      mockFetchSuccess([]);
      const ctrl = controllerFor('#captain');
      await ctrl.source('Jo');

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(body.get('name')).toBe('Jo');
      expect(body.get('club')).toBe('3');
      expect(body.get('action')).toBe('racketmanager_get_player_details');
    });

    it('captain selection sets captain fields', () => {
      container.innerHTML = `
        <input id="captain"><input id="captainId"><input id="contactno"><input id="contactemail">
      `;
      initTeamAutocomplete();

      const ctrl = controllerFor('#captain');
      ctrl.selectItem({ playerId: 9, value: 'Ann Lee', contactno: '0777', user_email: 'ann@example.com' });

      expect(container.querySelector('#captain').value).toBe('Ann Lee');
      expect(container.querySelector('#captainId').value).toBe('9');
      expect(container.querySelector('#contactno').value).toBe('0777');
      expect(container.querySelector('#contactemail').value).toBe('ann@example.com');
    });

    it('captain blur when empty clears captain fields', () => {
      container.innerHTML = `
        <input id="captain" value="Cap"><input id="captainId" value="18"><input id="contactno" value="0999"><input id="contactemail" value="cap@example.com">
      `;
      initTeamAutocomplete();

      const input = container.querySelector('#captain');
      input.value = '';
      input.dispatchEvent(new Event('blur'));

      expect(container.querySelector('#captain').value).toBe('');
      expect(container.querySelector('#captainId').value).toBe('');
      expect(container.querySelector('#contactno').value).toBe('');
      expect(container.querySelector('#contactemail').value).toBe('');
    });

    it('captain source queries with null club when clubId is missing or empty', async () => {
      container.innerHTML = `<input id="captain"><input id="clubId" value="">`;
      initTeamAutocomplete();

      mockFetchSuccess([]);
      const ctrl = controllerFor('#captain');
      await ctrl.source('Cap');

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(body.get('club')).toBeNull();
    });

    it('match secretary lookup uses the club_id field and populates on select', async () => {
      container.innerHTML = `
        <input id="match_secretary_name"><input id="club_id" value="9">
        <input id="match_secretary"><input id="match_secretary_contact_no"><input id="match_secretary_email">
      `;
      initTeamAutocomplete();

      mockFetchSuccess([{ value: 'Ann Lee', playerId: 5 }]);
      const ctrl = controllerFor('#match_secretary_name');
      const results = await ctrl.source('Ann');

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(body.get('club')).toBe('9');
      expect(results).toEqual([{ value: 'Ann Lee', playerId: 5 }]);

      ctrl.selectItem({
        value: 'Ann Lee',
        playerId: 5,
        contactno: '0777',
        user_email: 'ann@example.com',
      });

      expect(container.querySelector('#match_secretary_name').value).toBe('Ann Lee');
      expect(container.querySelector('#match_secretary').value).toBe('5');
      expect(container.querySelector('#match_secretary_contact_no').value).toBe('0777');
      expect(container.querySelector('#match_secretary_email').value).toBe('ann@example.com');
    });

    it('match secretary blur when empty clears secretary fields', () => {
      container.innerHTML = `
        <input id="match_secretary_name" value="Sec"><input id="match_secretary" value="31"><input id="match_secretary_contact_no" value="0444"><input id="match_secretary_email" value="sec@example.com">
      `;
      initTeamAutocomplete();

      const input = container.querySelector('#match_secretary_name');
      input.value = '';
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
      const ctrl = controllerFor('#match_secretary_name');
      await ctrl.source('Sec');

      const body = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(body.get('club')).toBeNull();
    });

    it('teamPlayer2 source queries player details with null club', async () => {
      container.innerHTML = `<input id="teamPlayer2">`;
      initTeamAutocomplete();

      mockFetchSuccess([]);
      const ctrl = controllerFor('#teamPlayer2');
      await ctrl.source('Bob');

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
});
