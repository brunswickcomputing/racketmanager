import {
  getEventTeamMatchDropdown,
  teamEditModal,
  initializeTeamsAdmin,
} from '../../../../src/js/features/teams/team-admin';
import { initializeAutocomplete, destroyAutocompletesInContainer } from '../../../../src/js/features/autocomplete';
import * as modalUtils from '../../../../src/js/features/modals/modal-utils.js';

describe('Team Admin feature', () => {
  let container;
  let originalFetch;

  beforeAll(() => {
    window.ajax_var = {
      url: '/wp-admin/admin-ajax.php',
      ajax_nonce: 'team-nonce-123',
    };
    initializeTeamsAdmin();
  });

  beforeEach(() => {
    document.body.innerHTML = '';
    container = document.createElement('div');
    document.body.appendChild(container);
    jest.clearAllMocks();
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
    if (container && container.parentNode) {
      container.parentNode.removeChild(container);
    }
    jest.restoreAllMocks();
  });

  describe('getEventTeamMatchDropdown', () => {
    it('returns early when #event_id is not in DOM or has empty value', async () => {
      await getEventTeamMatchDropdown('10');
      expect(global.fetch).not.toHaveBeenCalled();

      container.innerHTML = '<input id="event_id" value="" />';
      await getEventTeamMatchDropdown('10');
      expect(global.fetch).not.toHaveBeenCalled();
    });

    it('hides matches & set-team button and loads matches dropdown on valid eventId', async () => {
      container.innerHTML = `
        <input id="event_id" value="42" />
        <div id="matches" style="display: block;">Old matches</div>
        <button id="setTeamButton" style="display: block;">Set Team</button>
        <div id="headerResponse" style="display: none;">
          <div id="headerResponseText"></div>
        </div>
      `;

      global.fetch.mockResolvedValueOnce({
        ok: true,
        text: async () => '<div>Match Options</div>',
      });

      await getEventTeamMatchDropdown('99');

      expect(global.fetch).toHaveBeenCalledWith(
        '/wp-admin/admin-ajax.php',
        expect.objectContaining({
          method: 'POST',
          body: expect.stringContaining('action=racketmanager_get_event_team_match_dropdown'),
        })
      );
      const bodyStr = global.fetch.mock.calls[0][1].body;
      expect(bodyStr).toContain('eventId=42');
      expect(bodyStr).toContain('teamId=99');
      expect(bodyStr).toContain('security=team-nonce-123');

      expect(document.getElementById('matches').style.display).not.toBe('none');
      expect(document.getElementById('matches').innerHTML).toBe('<div>Match Options</div>');
    });

    it('handles error status in fetch by invoking handleAjaxError and showing headerResponse', async () => {
      container.innerHTML = `
        <input id="event_id" value="42" />
        <div id="matches" style="display: block;"></div>
        <button id="setTeamButton"></button>
        <div id="headerResponse" style="display: none;">
          <div id="headerResponseText"></div>
        </div>
      `;

      global.fetch.mockResolvedValueOnce({
        ok: false,
        status: 500,
        statusText: 'Internal Server Error',
        json: async () => ({ data: { message: 'Failed to load matches' } }),
      });

      await getEventTeamMatchDropdown('99');

      expect(document.getElementById('headerResponse').style.display).not.toBe('none');
      expect(document.getElementById('headerResponseText').innerHTML).toBe('Failed to load matches');
      expect(document.getElementById('matches').style.display).toBe('none');
    });
  });

  describe('teamEditModal', () => {
    it('binds captain autocomplete in fetched markup once, even after fragment initialization', async () => {
      const originalJQuery = global.jQuery;
      delete global.jQuery;
      delete window.jQuery;
      container.innerHTML = '<div id="splashBlockModal"></div><div id="teamModal"></div>';
      global.fetch.mockResolvedValue({
        ok: true,
        text: async () => '<div><input id="captain-event10" class="teamcaptain"><input id="captainId-event10"></div>',
      });
      const loaded = jest.fn();
      document.addEventListener('rm:content-loaded', loaded);
      try {
        await teamEditModal(null, '1', '10');
        const modal = document.getElementById('teamModal');
        const captain = modal.querySelector('.teamcaptain');
        expect(captain._autocompleteController).toBeDefined();
        expect(captain.getAttribute('role')).toBe('combobox');
        expect(loaded).toHaveBeenCalledTimes(1);
        expect(loaded.mock.calls[0][0].detail.container).toBe(modal);
        const controller = captain._autocompleteController;
        initializeAutocomplete(modal);
        expect(captain._autocompleteController).toBe(controller);
        await teamEditModal(null, '1', '10');
        expect(captain._autocompleteController).toBeUndefined();
        expect(modal.querySelector('.teamcaptain')._autocompleteController).toBeDefined();
      } finally {
        destroyAutocompletesInContainer(document.getElementById('teamModal'));
        document.removeEventListener('rm:content-loaded', loaded);
        global.jQuery = originalJQuery;
        window.jQuery = originalJQuery;
      }
    });

    it('prevents default event action if present, shows loading modal, and loads modal content', async () => {
      container.innerHTML = `
        <div id="splashBlockModal"></div>
        <div id="teamModal"></div>
        <div id="rolesResponse" style="display: block;">
          <div id="rolesResponseText"></div>
        </div>
      `;

      global.fetch.mockResolvedValueOnce({
        ok: true,
        text: async () => '<div>Team Edit Content</div>',
      });

      const fakeEvt = { preventDefault: jest.fn() };
      await teamEditModal(fakeEvt, 'team-1', 'event-2');

      expect(fakeEvt.preventDefault).toHaveBeenCalled();
      expect(document.getElementById('rolesResponse').style.display).toBe('none');

      expect(global.fetch).toHaveBeenCalledWith(
        '/wp-admin/admin-ajax.php',
        expect.objectContaining({
          method: 'POST',
          body: expect.stringContaining('action=racketmanager_team_edit_modal'),
        })
      );
      const bodyStr = global.fetch.mock.calls[0][1].body;
      expect(bodyStr).toContain('teamId=team-1');
      expect(bodyStr).toContain('eventId=event-2');

      expect(document.getElementById('teamModal').style.display).not.toBe('none');
      expect(document.getElementById('teamModal').innerHTML).toBe('<div>Team Edit Content</div>');
    });

    it('hides loading modal asynchronously and disposes previous modal instance before rendering', async () => {
      container.innerHTML = `
        <div id="loadingModal"></div>
        <div id="teamModal"></div>
        <div id="rolesResponse">
          <div id="rolesResponseText"></div>
        </div>
      `;

      const showModalSpy = jest.spyOn(modalUtils, 'showModal');
      const hideModalAsyncSpy = jest.spyOn(modalUtils, 'hideModalAsync').mockResolvedValue();
      const disposeModalSpy = jest.spyOn(modalUtils, 'disposeModal');

      global.fetch.mockResolvedValueOnce({
        ok: true,
        text: async () => '<div>Team Edit Content</div>',
      });

      await teamEditModal(null, 'team-1', 'event-2');

      expect(showModalSpy).toHaveBeenCalledWith('#loadingModal');
      expect(hideModalAsyncSpy).toHaveBeenCalledWith('#loadingModal');
      expect(disposeModalSpy).toHaveBeenCalledWith(document.getElementById('teamModal'));
      expect(showModalSpy).toHaveBeenCalledWith(document.getElementById('teamModal'));
    });

    it('ensures loading modal hide completes before team modal is shown during transition', async () => {
      container.innerHTML = `
        <div id="loadingModal"></div>
        <div id="teamModal"></div>
        <div id="rolesResponse">
          <div id="rolesResponseText"></div>
        </div>
      `;

      let hideFinished = false;
      let showCalledAfterHide = false;

      jest.spyOn(modalUtils, 'showModal').mockImplementation((modal) => {
        if (modal === document.getElementById('teamModal')) {
          showCalledAfterHide = hideFinished;
        }
      });

      jest.spyOn(modalUtils, 'hideModalAsync').mockImplementation(async () => {
        await new Promise((resolve) => setTimeout(resolve, 50));
        hideFinished = true;
      });

      global.fetch.mockResolvedValueOnce({
        ok: true,
        text: async () => '<div>Team Edit Content</div>',
      });

      await teamEditModal(null, 'team-1', 'event-2');

      expect(hideFinished).toBe(true);
      expect(showCalledAfterHide).toBe(true);
    });

    it('works when event is null or does not have preventDefault', async () => {
      container.innerHTML = `
        <div id="splashBlockModal"></div>
        <div id="teamModal"></div>
        <div id="rolesResponse">
          <div id="rolesResponseText"></div>
        </div>
      `;

      global.fetch.mockResolvedValue({
        ok: true,
        text: async () => '<div>content</div>',
      });

      await expect(teamEditModal(null, 'team-1', 'event-2')).resolves.not.toThrow();
      await expect(teamEditModal({}, 'team-1', 'event-2')).resolves.not.toThrow();
    });

    it('handles modal exceptions gracefully in try/catch blocks', async () => {
      container.innerHTML = `
        <div id="splashBlockModal"></div>
        <div id="teamModal"></div>
        <div id="rolesResponse">
          <div id="rolesResponseText"></div>
        </div>
      `;

      const consoleErrorSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
      window.bootstrap.Modal.getOrCreateInstance.mockImplementation(() => {
        throw new Error('Bootstrap modal error');
      });

      global.fetch.mockResolvedValueOnce({
        ok: true,
        text: async () => '<div>Content</div>',
      });

      await teamEditModal(null, 'team-1', 'event-2');
      expect(consoleErrorSpy).toHaveBeenCalled();

      consoleErrorSpy.mockRestore();
    });

    it('handles error status with valid JSON containing message', async () => {
      container.innerHTML = `
        <div id="splashBlockModal"></div>
        <div id="teamModal"></div>
        <div id="rolesResponse" style="display: none;">
          <div id="rolesResponseText"></div>
        </div>
      `;

      global.fetch.mockResolvedValueOnce({
        ok: false,
        status: 400,
        statusText: 'Bad Request',
        text: async () => '{"message":"Team editing not allowed"}',
      });

      await teamEditModal(null, 'team-1', 'event-2');

      expect(document.getElementById('rolesResponseText').innerHTML).toBe('Team editing not allowed');
      expect(document.getElementById('rolesResponse').style.display).not.toBe('none');
    });

    it('handles error status with valid JSON lacking message (fallback text)', async () => {
      container.innerHTML = `
        <div id="splashBlockModal"></div>
        <div id="teamModal"></div>
        <div id="rolesResponse" style="display: none;">
          <div id="rolesResponseText"></div>
        </div>
      `;

      global.fetch.mockResolvedValueOnce({
        ok: false,
        status: 400,
        statusText: 'Bad Request',
        text: async () => '{}',
      });

      await teamEditModal(null, 'team-1', 'event-2');

      expect(document.getElementById('rolesResponseText').innerHTML).toBe('An error occurred');
      expect(document.getElementById('rolesResponse').style.display).not.toBe('none');
    });

    it('handles error status with invalid JSON by delegating to handleAjaxError', async () => {
      container.innerHTML = `
        <div id="splashBlockModal"></div>
        <div id="teamModal"></div>
        <div id="rolesResponse" style="display: none;">
          <div id="rolesResponseText"></div>
        </div>
      `;

      global.fetch.mockResolvedValueOnce({
        ok: false,
        status: 500,
        statusText: 'Server Error',
        text: async () => '<htm lang="en-gb">Not JSON</html>',
      });

      await teamEditModal(null, 'team-1', 'event-2');

      expect(document.getElementById('rolesResponseText').innerHTML).toBe('Server Error');
      expect(document.getElementById('rolesResponse').style.display).not.toBe('none');
      expect(document.getElementById('rolesResponse').className).toContain('alert--danger');
    });
  });

  describe('initializeTeamsAdmin', () => {
    it('triggers getEventTeamMatchDropdown on #teamId change', () => {
      container.innerHTML = `
        <input id="event_id" value="101" />
        <select id="teamId">
          <option value="1">Team 1</option>
          <option value="2">Team 2</option>
        </select>
        <div id="matches"></div>
        <button id="setTeamButton"></button>
      `;

      global.fetch.mockResolvedValueOnce({
        ok: true,
        text: async () => '<div>options</div>',
      });

      const teamSelect = document.getElementById('teamId');
      teamSelect.value = '2';
      teamSelect.dispatchEvent(new Event('change', { bubbles: true }));

      expect(global.fetch).toHaveBeenCalledWith(
        '/wp-admin/admin-ajax.php',
        expect.objectContaining({
          method: 'POST',
          body: expect.stringContaining('action=racketmanager_get_event_team_match_dropdown'),
        })
      );
    });

    it('triggers teamEditModal on [data-action="open-team-edit-modal"] click', () => {
      container.innerHTML = `
        <div id="splashBlockModal"></div>
        <div id="teamModal"></div>
        <div id="rolesResponse"><div id="rolesResponseText"></div></div>
        <button data-action="open-team-edit-modal" data-team-id="55" data-event-id="77">Edit</button>
      `;

      global.fetch.mockResolvedValueOnce({
        ok: true,
        text: async () => '<div>modal</div>',
      });

      const btn = document.querySelector('[data-action="open-team-edit-modal"]');
      btn.click();

      expect(global.fetch).toHaveBeenCalledWith(
        '/wp-admin/admin-ajax.php',
        expect.objectContaining({
          method: 'POST',
          body: expect.stringContaining('action=racketmanager_team_edit_modal'),
        })
      );
    });

    it('reveals #setTeamButton on change of [data-action="show-set-team-button"] without submitting parent form', () => {
      const form = document.createElement('form');
      form.id = 'team-order-validate';
      form.submit = jest.fn();

      const select = document.createElement('select');
      select.id = 'matchId';
      select.setAttribute('data-action', 'show-set-team-button');
      const opt = document.createElement('option');
      opt.value = '101';
      select.appendChild(opt);
      select.value = '101';

      const setTeamButton = document.createElement('button');
      setTeamButton.id = 'setTeamButton';
      setTeamButton.style.display = 'none';

      form.appendChild(select);
      form.appendChild(setTeamButton);
      container.appendChild(form);

      expect(setTeamButton.style.display).toBe('none');

      select.dispatchEvent(new Event('change', { bubbles: true }));

      // #setTeamButton is revealed
      expect(setTeamButton.style.display).not.toBe('none');
      // Parent form submit is NOT called
      expect(form.submit).not.toHaveBeenCalled();
    });

    it('falls back to document.querySelector(#setTeamButton) when Racketmanager.show_set_team_button is not a function', () => {
      const originalShow = globalThis.Racketmanager?.show_set_team_button;
      delete globalThis.Racketmanager.show_set_team_button;

      container.innerHTML = `
        <select data-action="show-set-team-button">
          <option value="1">Match 1</option>
        </select>
        <button id="setTeamButton" style="display: none;">Set Team</button>
      `;

      const select = container.querySelector('[data-action="show-set-team-button"]');
      const btn = document.getElementById('setTeamButton');
      expect(btn.style.display).toBe('none');

      select.dispatchEvent(new Event('change', { bubbles: true }));
      expect(btn.style.display).toBe('');

      // When #setTeamButton does not exist in DOM, does not throw
      btn.remove();
      expect(() => {
        select.dispatchEvent(new Event('change', { bubbles: true }));
      }).not.toThrow();

      if (originalShow) {
        globalThis.Racketmanager.show_set_team_button = originalShow;
      }
    });

    it('ignores change events on elements not matching data-action="show-set-team-button"', () => {
      container.innerHTML = `
        <input id="otherInput" value="abc" />
        <button id="setTeamButton" style="display: none;">Set Team</button>
      `;

      const input = document.getElementById('otherInput');
      input.dispatchEvent(new Event('change', { bubbles: true }));

      expect(document.getElementById('setTeamButton').style.display).toBe('none');

      // Also when target has no closest method
      expect(() => {
        document.dispatchEvent(new Event('change'));
      }).not.toThrow();
    });

    it('provides globalThis.Racketmanager.show_set_team_button that shows #setTeamButton', () => {
      container.innerHTML = `<button id="setTeamButton" style="display: none;"></button>`;
      expect(typeof globalThis.Racketmanager?.show_set_team_button).toBe('function');

      globalThis.Racketmanager.show_set_team_button();
      expect(document.getElementById('setTeamButton').style.display).not.toBe('none');
    });

    it('handles subsequent initialization and initializes when globalThis.Racketmanager is undefined', () => {
      delete globalThis.Racketmanager;
      initializeTeamsAdmin();
      expect(typeof globalThis.Racketmanager?.show_set_team_button).toBe('function');
    });
  });
});
