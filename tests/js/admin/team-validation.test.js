/**
 * Tests for admin team form validation.
 */
import {
  validateTeamPlayerForm,
  handleTeamFormSubmit,
  initTeamValidation,
  checkTeamNameExists,
  checkRequiredPlayers,
  checkClubSelected,
  displayValidationErrorMessage,
} from '../../../src/js/admin/features/forms/team-validation.js';

describe('Admin feature: team-validation', () => {
  let container;
  let originalFetch;
  let mockFetch;

  beforeEach(() => {
    window.ajaxurl = '/wp-admin/admin-ajax.php';
    window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'test-nonce' };
    originalFetch = global.fetch;
    mockFetch = jest.fn();
    global.fetch = mockFetch;

    container = document.createElement('div');
    document.body.appendChild(container);
  });

  afterEach(() => {
    document.body.removeChild(container);
    if (originalFetch !== undefined) {
      global.fetch = originalFetch;
    } else {
      delete global.fetch;
    }
    jest.clearAllMocks();
  });

  it('fails validation when team name is empty and sets error message', async () => {
    container.innerHTML = `
      <form id="teamPlayerFrm">
        <input type="text" id="team" value="">
        <input type="hidden" id="team_id" value="">
        <input type="text" id="teamPlayer1" value="Player One">
        <input type="hidden" id="clubId" value="10">
        <div id="errorMsg" style="display:none;"></div>
      </form>
    `;

    const preventDefault = jest.fn();
    const result = await validateTeamPlayerForm({ preventDefault });

    expect(result).toBe(false);
    expect(preventDefault).toHaveBeenCalled();
    const errorMsg = container.querySelector('#errorMsg');
    expect(errorMsg.textContent).toContain('Team name not set');
  });

  it('fails validation when player 1 is empty', async () => {
    container.innerHTML = `
      <form id="teamPlayerFrm">
        <input type="text" id="team" value="Leigh 1">
        <input type="hidden" id="team_id" value="5">
        <input type="text" id="teamPlayer1" value="">
        <input type="hidden" id="clubId" value="10">
        <div id="errorMsg" style="display:none;"></div>
      </form>
    `;

    const preventDefault = jest.fn();
    const result = await validateTeamPlayerForm({ preventDefault });

    expect(result).toBe(false);
    expect(preventDefault).toHaveBeenCalled();
    expect(container.querySelector('#errorMsg').textContent).toContain('Player 1 not set');
  });

  it('fails validation when club is not selected (0 or empty)', async () => {
    container.innerHTML = `
      <form id="teamPlayerFrm">
        <input type="text" id="team" value="Leigh 1">
        <input type="hidden" id="team_id" value="5">
        <input type="text" id="teamPlayer1" value="Player One">
        <input type="hidden" id="clubId" value="0">
        <div id="errorMsg" style="display:none;"></div>
      </form>
    `;

    const preventDefault = jest.fn();
    const result = await validateTeamPlayerForm({ preventDefault });

    expect(result).toBe(false);
    expect(preventDefault).toHaveBeenCalled();
    expect(container.querySelector('#errorMsg').textContent).toContain('Club not set');
  });

  it('passes validation when all required fields are present', async () => {
    container.innerHTML = `
      <form id="teamPlayerFrm">
        <input type="text" id="team" value="Leigh 1">
        <input type="hidden" id="team_id" value="5">
        <input type="text" id="teamPlayer1" value="Player One">
        <input type="hidden" id="clubId" value="12">
        <div id="errorMsg" style="display:none;"></div>
      </form>
    `;

    const preventDefault = jest.fn();
    const result = await validateTeamPlayerForm({ preventDefault });

    expect(result).toBe(true);
    expect(preventDefault).not.toHaveBeenCalled();
  });

  it('initTeamValidation registers submit handler on the form', async () => {
    container.innerHTML = `
      <form id="teamPlayerFrm">
        <input type="text" id="team" value="">
        <input type="hidden" id="team_id" value="">
        <input type="text" id="teamPlayer1" value="">
        <input type="hidden" id="clubId" value="0">
        <div id="errorMsg" style="display:none;"></div>
      </form>
    `;

    initTeamValidation(container);

    const form = container.querySelector('#teamPlayerFrm');
    const submitEvent = new Event('submit', { cancelable: true });
    form.dispatchEvent(submitEvent);

    expect(submitEvent.defaultPrevented).toBe(true);
    await Promise.resolve();
    expect(container.querySelector('#errorMsg').textContent).toContain('Team name not set');
  });

  it('fails validation when team element is missing from the DOM', async () => {
    container.innerHTML = `
      <form id="teamPlayerFrm">
        <input type="text" id="teamPlayer1" value="Player One">
        <input type="hidden" id="clubId" value="10">
        <div id="errorMsg" style="display:none;"></div>
      </form>
    `;
    const preventDefault = jest.fn();
    expect(await validateTeamPlayerForm({ preventDefault })).toBe(false);
    expect(container.querySelector('#errorMsg').textContent).toContain('Team name not set');
  });

  it('fails validation when teamPlayer1 element is missing from the DOM', async () => {
    container.innerHTML = `
      <form id="teamPlayerFrm">
        <input type="text" id="team" value="Leigh 1">
        <input type="hidden" id="team_id" value="5">
        <input type="hidden" id="clubId" value="10">
        <div id="errorMsg" style="display:none;"></div>
      </form>
    `;
    const preventDefault = jest.fn();
    expect(await validateTeamPlayerForm({ preventDefault })).toBe(false);
    expect(container.querySelector('#errorMsg').textContent).toContain('Player 1 not set');
  });

  it('passes validation when player 2 is set with a valid non-empty value', async () => {
    container.innerHTML = `
      <form id="teamPlayerFrm">
        <input type="text" id="team" value="Leigh 1">
        <input type="hidden" id="team_id" value="5">
        <input type="text" id="teamPlayer1" value="Player One">
        <input type="hidden" id="teamPlayerId2" value="42">
        <input type="hidden" id="clubId" value="10">
        <div id="errorMsg" style="display:none;"></div>
      </form>
    `;
    const preventDefault = jest.fn();
    expect(await validateTeamPlayerForm({ preventDefault })).toBe(true);
    expect(preventDefault).not.toHaveBeenCalled();
  });

  it('fails validation when clubId element is missing from DOM', async () => {
    container.innerHTML = `
      <form id="teamPlayerFrm">
        <input type="text" id="team" value="Leigh 1">
        <input type="hidden" id="team_id" value="5">
        <input type="text" id="teamPlayer1" value="Player One">
        <div id="errorMsg" style="display:none;"></div>
      </form>
    `;
    const preventDefault = jest.fn();
    expect(await validateTeamPlayerForm({ preventDefault })).toBe(false);
    expect(container.querySelector('#errorMsg').textContent).toContain('Club not set');
  });

  it('fails validation when clubId value is an empty string', async () => {
    container.innerHTML = `
      <form id="teamPlayerFrm">
        <input type="text" id="team" value="Leigh 1">
        <input type="hidden" id="team_id" value="5">
        <input type="text" id="teamPlayer1" value="Player One">
        <input type="hidden" id="clubId" value="">
        <div id="errorMsg" style="display:none;"></div>
      </form>
    `;
    const preventDefault = jest.fn();
    expect(await validateTeamPlayerForm({ preventDefault })).toBe(false);
    expect(container.querySelector('#errorMsg').textContent).toContain('Club not set');
  });

  it('fails validation without throwing when #errorMsg element is absent', async () => {
    container.innerHTML = `
      <form id="teamPlayerFrm">
        <input type="text" id="team" value="">
        <input type="hidden" id="team_id" value="">
      </form>
    `;
    const preventDefault = jest.fn();
    expect(await validateTeamPlayerForm({ preventDefault })).toBe(false);
    expect(preventDefault).toHaveBeenCalled();
  });

  it('handles invocation without event argument or with event missing preventDefault', async () => {
    container.innerHTML = `
      <form id="teamPlayerFrm">
        <input type="text" id="team" value="">
      </form>
    `;
    await expect(validateTeamPlayerForm()).resolves.toBe(false);
    await expect(validateTeamPlayerForm({})).resolves.toBe(false);
    await expect(validateTeamPlayerForm({ preventDefault: null })).resolves.toBe(false);
  });

  it('handles null root or root without querySelector in initTeamValidation', () => {
    expect(() => initTeamValidation(null)).not.toThrow();
    expect(() => initTeamValidation({})).not.toThrow();
  });

  it('does not throw when #teamPlayerFrm is not found in root', () => {
    const emptyContainer = document.createElement('div');
    expect(() => initTeamValidation(emptyContainer)).not.toThrow();
  });

  it('attaches listener using default root = document when called without arguments', () => {
    container.innerHTML = `
      <form id="teamPlayerFrm">
        <input type="text" id="team" value="">
        <input type="hidden" id="clubId" value="0">
        <div id="errorMsg" style="display:none;"></div>
      </form>
    `;
    initTeamValidation();

    const form = document.querySelector('#teamPlayerFrm');
    const submitEvent = new Event('submit', { cancelable: true });
    form.dispatchEvent(submitEvent);

    expect(submitEvent.defaultPrevented).toBe(true);
  });

  describe('duplicate team name check via AJAX', () => {
    const renderForm = ({ teamName = 'New Team', teamId = '' } = {}) => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="${teamName}">
          <input type="hidden" id="team_id" value="${teamId}">
          <input type="text" id="teamPlayer1" value="Player One">
          <input type="hidden" id="clubId" value="10">
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;
    };

    it('posts the team name, action, and nonce via fetch when team id is empty', async () => {
      renderForm({ teamName: 'New Team' });
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: false }),
      });

      await validateTeamPlayerForm({ preventDefault: jest.fn() });

      expect(mockFetch).toHaveBeenCalledTimes(1);
      const [url, options] = mockFetch.mock.calls[0];
      expect(url).toBe('/wp-admin/admin-ajax.php');
      expect(options.method).toBe('POST');
      expect(options.headers['Content-Type']).toBe('application/x-www-form-urlencoded; charset=UTF-8');
      const params = new URLSearchParams(options.body);
      expect(params.get('name')).toBe('New Team');
      expect(params.get('action')).toBe('racketmanager_check_team_exists');
      expect(params.get('security')).toBe('test-nonce');
    });

    it('does not check for duplicates when an existing team id is set', async () => {
      renderForm({ teamName: 'Existing Team', teamId: '5' });
      expect(await validateTeamPlayerForm({ preventDefault: jest.fn() })).toBe(true);
      expect(mockFetch).not.toHaveBeenCalled();
    });

    it('fails validation with "Team already exists" when the server reports a duplicate', async () => {
      renderForm({ teamName: 'Leigh 1' });
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: true }),
      });

      const preventDefault = jest.fn();
      expect(await validateTeamPlayerForm({ preventDefault })).toBe(false);
      expect(preventDefault).toHaveBeenCalled();
      expect(container.querySelector('#errorMsg').textContent).toContain('Team already exists');
    });

    it('passes validation when the server reports the name is available', async () => {
      renderForm({ teamName: 'Fresh Team' });
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: false }),
      });

      const preventDefault = jest.fn();
      expect(await validateTeamPlayerForm({ preventDefault })).toBe(true);
      expect(preventDefault).not.toHaveBeenCalled();
    });

    it('fails validation with an error message when the duplicate check request fails (fail-closed)', async () => {
      renderForm({ teamName: 'Leigh 1' });
      mockFetch.mockResolvedValueOnce({
        ok: false,
        status: 500,
      });

      expect(await validateTeamPlayerForm({ preventDefault: jest.fn() })).toBe(false);
      expect(container.querySelector('#errorMsg').textContent).toContain('Error with team name check');
    });

    it('fails validation with an error message when fetch throws a network error', async () => {
      renderForm({ teamName: 'Leigh 1' });
      mockFetch.mockRejectedValueOnce(new Error('Network offline'));

      expect(await validateTeamPlayerForm({ preventDefault: jest.fn() })).toBe(false);
      expect(container.querySelector('#errorMsg').textContent).toContain('Error with team name check');
    });

    it('reports Player 2 not set when the optional second player field is empty', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="Leigh 1">
          <input type="hidden" id="team_id" value="5">
          <input type="text" id="teamPlayer1" value="Player One">
          <input type="hidden" id="teamPlayerId2" value="">
          <input type="hidden" id="clubId" value="10">
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;

      expect(await validateTeamPlayerForm({ preventDefault: jest.fn() })).toBe(false);
      expect(container.querySelector('#errorMsg').textContent).toContain('Player 2 not set');
    });

    it('triggers duplicate check when team_id element is missing from the form', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="New Team">
          <input type="text" id="teamPlayer1" value="Player One">
          <input type="hidden" id="clubId" value="10">
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: false }),
      });
      await validateTeamPlayerForm({ preventDefault: jest.fn() });
      expect(mockFetch).toHaveBeenCalledTimes(1);
    });

    it('does not crash and continues validation when fetch is undefined', async () => {
      renderForm({ teamName: 'New Team' });
      delete global.fetch;
      expect(await validateTeamPlayerForm({ preventDefault: jest.fn() })).toBe(true);
    });

    it('passes validation when duplicate check AJAX response is null or missing data', async () => {
      renderForm({ teamName: 'New Team' });
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => null,
      });
      expect(await validateTeamPlayerForm({ preventDefault: jest.fn() })).toBe(true);

      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: null }),
      });
      expect(await validateTeamPlayerForm({ preventDefault: jest.fn() })).toBe(true);
    });
  });

  describe('handleTeamFormSubmit and double submit protection', () => {
    it('submits form via requestSubmit on successful validation and keeps submit lock through navigation', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="Valid Team">
          <input type="hidden" id="team_id" value="10">
          <input type="text" id="teamPlayer1" value="Player One">
          <input type="hidden" id="clubId" value="5">
          <button type="submit" id="submitBtn" name="action" value="save_team">Save</button>
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;
      const form = container.querySelector('#teamPlayerFrm');
      const submitBtn = container.querySelector('#submitBtn');
      const requestSubmitSpy = jest.fn();
      form.requestSubmit = requestSubmitSpy;

      const event = new Event('submit', { cancelable: true });
      Object.defineProperty(event, 'submitter', { value: submitBtn });
      const submitPromise = handleTeamFormSubmit(event);

      expect(event.defaultPrevented).toBe(true);
      const result = await submitPromise;
      expect(result).toBe(true);
      expect(requestSubmitSpy).toHaveBeenCalledTimes(1);
      expect(requestSubmitSpy).toHaveBeenCalledWith(submitBtn);

      // Verify the lock remains active during navigation
      expect(form._isSubmitting).toBe(true);
      const secondEvent = new Event('submit', { cancelable: true });
      expect(await handleTeamFormSubmit(secondEvent)).toBe(false);
      expect(requestSubmitSpy).toHaveBeenCalledTimes(1);
    });

    it('falls back to form.submit() and appends submitter hidden input when requestSubmit is unavailable', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="Valid Team">
          <input type="hidden" id="team_id" value="10">
          <input type="text" id="teamPlayer1" value="Player One">
          <input type="hidden" id="clubId" value="5">
          <button type="submit" id="submitBtn" name="action" value="custom_action">Save</button>
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;
      const form = container.querySelector('#teamPlayerFrm');
      const submitBtn = container.querySelector('#submitBtn');
      form.requestSubmit = undefined;
      const submitSpy = jest.fn();
      form.submit = submitSpy;

      const event = new Event('submit', { cancelable: true });
      Object.defineProperty(event, 'submitter', { value: submitBtn });
      const result = await handleTeamFormSubmit(event);

      expect(result).toBe(true);
      expect(submitSpy).toHaveBeenCalledTimes(1);
      const hiddenInput = form.querySelector('input[type="hidden"][name="action"][data-rm-submitter]');
      expect(hiddenInput).not.toBeNull();
      expect(hiddenInput.value).toBe('custom_action');
    });

    it('allows submission to proceed without preventing default when _bypassAsyncValidation is true', async () => {
      const form = document.createElement('form');
      form._bypassAsyncValidation = true;
      const event = new Event('submit', { cancelable: true });
      Object.defineProperty(event, 'currentTarget', { value: form });

      const result = await handleTeamFormSubmit(event);
      expect(result).toBe(true);
      expect(event.defaultPrevented).toBe(false);
    });

    it('clears submission lock when validation fails so user can correct and resubmit', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="">
          <input type="hidden" id="team_id" value="">
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;
      const form = container.querySelector('#teamPlayerFrm');
      const requestSubmitSpy = jest.fn();
      form.requestSubmit = requestSubmitSpy;

      const event = new Event('submit', { cancelable: true });
      const result = await handleTeamFormSubmit(event);

      expect(result).toBe(false);
      expect(form._isSubmitting).toBe(false);
      expect(requestSubmitSpy).not.toHaveBeenCalled();
    });

    it('prevents double form submission while validation is in progress', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="New Team">
          <input type="hidden" id="team_id" value="">
          <input type="text" id="teamPlayer1" value="Player One">
          <input type="hidden" id="clubId" value="5">
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;
      const form = container.querySelector('#teamPlayerFrm');
      const requestSubmitSpy = jest.fn();
      form.requestSubmit = requestSubmitSpy;

      let resolveFetch;
      mockFetch.mockReturnValueOnce(new Promise((resolve) => {
        resolveFetch = resolve;
      }));

      const event1 = new Event('submit', { cancelable: true });
      const promise1 = handleTeamFormSubmit(event1);

      // Trigger second submit while first is awaiting fetch
      const event2 = new Event('submit', { cancelable: true });
      const promise2 = handleTeamFormSubmit(event2);

      expect(await promise2).toBe(false);

      resolveFetch({
        ok: true,
        json: async () => ({ data: false }),
      });

      expect(await promise1).toBe(true);
      expect(requestSubmitSpy).toHaveBeenCalledTimes(1);
    });

    it('clears submit lock when HTML5 constraint validation fails during async check', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="Valid Team">
          <input type="hidden" id="team_id" value="10">
          <input type="text" id="teamPlayer1" value="Player One">
          <input type="hidden" id="clubId" value="5">
          <button type="submit" id="submitBtn">Save</button>
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;
      const form = container.querySelector('#teamPlayerFrm');
      const requestSubmitSpy = jest.fn();
      form.requestSubmit = requestSubmitSpy;
      form.checkValidity = jest.fn(() => false);
      form.reportValidity = jest.fn();

      const event = new Event('submit', { cancelable: true });
      const result = await handleTeamFormSubmit(event);

      expect(result).toBe(false);
      expect(form.reportValidity).toHaveBeenCalled();
      expect(form._isSubmitting).toBe(false);
      expect(requestSubmitSpy).not.toHaveBeenCalled();
    });

    it('clears submit lock when requestSubmit throws an error', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="Valid Team">
          <input type="hidden" id="team_id" value="10">
          <input type="text" id="teamPlayer1" value="Player One">
          <input type="hidden" id="clubId" value="5">
          <button type="submit" id="submitBtn">Save</button>
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;
      const form = container.querySelector('#teamPlayerFrm');
      form.requestSubmit = jest.fn(() => {
        throw new TypeError('Invalid submitter');
      });

      const event = new Event('submit', { cancelable: true });
      const result = await handleTeamFormSubmit(event);

      expect(result).toBe(false);
      expect(form._isSubmitting).toBe(false);
    });

    it('restores submit lock on bfcache pageshow so form can be submitted again', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="Valid Team">
          <input type="hidden" id="team_id" value="10">
          <input type="text" id="teamPlayer1" value="Player One">
          <input type="hidden" id="clubId" value="5">
          <button type="submit" id="submitBtn">Save</button>
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;
      const form = container.querySelector('#teamPlayerFrm');
      const requestSubmitSpy = jest.fn();
      form.requestSubmit = requestSubmitSpy;

      initTeamValidation(container);

      const event = new Event('submit', { cancelable: true });
      const result = await handleTeamFormSubmit(event);

      expect(result).toBe(true);
      expect(form._isSubmitting).toBe(true);

      // Simulate bfcache restore via pageshow with persisted = true
      const pageShowEvent = new Event('pageshow');
      Object.defineProperty(pageShowEvent, 'persisted', { value: true });
      window.dispatchEvent(pageShowEvent);

      expect(form._isSubmitting).toBe(false);

      // Verify form can be submitted again
      const secondSubmit = await handleTeamFormSubmit(new Event('submit', { cancelable: true }));
      expect(secondSubmit).toBe(true);
      expect(requestSubmitSpy).toHaveBeenCalledTimes(2);
    });

    it('dispatches and bypasses native requestSubmit with submitter in real jsdom environment', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="Valid Team">
          <input type="hidden" id="team_id" value="10">
          <input type="text" id="teamPlayer1" value="Player One">
          <input type="hidden" id="clubId" value="5">
          <button type="submit" id="submitBtn" name="action" value="save_team">Save</button>
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;
      const form = container.querySelector('#teamPlayerFrm');
      const submitBtn = container.querySelector('#submitBtn');
      expect(typeof form.requestSubmit).toBe('function');

      form.addEventListener('submit', handleTeamFormSubmit);

      const submitEvents = [];
      form.addEventListener('submit', (e) => {
        submitEvents.push({
          defaultPrevented: e.defaultPrevented,
          bypass: form._bypassAsyncValidation,
          submitterName: e.submitter?.name,
        });
      });

      // Suppress jsdom's default form navigation "Not implemented: HTMLFormElement.prototype.requestSubmit" message
      const consoleSpy = jest.spyOn(console, 'error').mockImplementation(() => {});

      try {
        submitBtn.click();
        await new Promise((resolve) => setTimeout(resolve, 10));

        expect(submitEvents.length).toBe(2);
        expect(submitEvents[0].defaultPrevented).toBe(true);
        expect(submitEvents[1].defaultPrevented).toBe(false);
        expect(submitEvents[1].submitterName).toBe('action');

        expect(form._isSubmitting).toBe(true);
        expect(form._bypassAsyncValidation).toBe(false);

        submitBtn.click();
        await new Promise((resolve) => setTimeout(resolve, 10));

        expect(submitEvents.length).toBe(3);
        expect(submitEvents[2].defaultPrevented).toBe(true);
      } finally {
        consoleSpy.mockRestore();
      }
    });
  });

  describe('validation message order and edge cases', () => {
    it('maintains exact error message ordering when all validations fail (empty team name)', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="">
          <input type="hidden" id="team_id" value="">
          <input type="text" id="teamPlayer1" value="">
          <input type="hidden" id="teamPlayerId2" value="">
          <input type="hidden" id="clubId" value="0">
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;

      const preventDefault = jest.fn();
      const result = await validateTeamPlayerForm({ preventDefault });

      expect(result).toBe(false);
      expect(preventDefault).toHaveBeenCalled();
      expect(container.querySelector('#errorMsg').textContent).toBe(
        'Team name not set\nPlayer 1 not set\nPlayer 2 not set\nClub not set\n'
      );
    });

    it('maintains exact error message ordering when team already exists and club is missing', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="Duplicate Team">
          <input type="hidden" id="team_id" value="">
          <input type="text" id="teamPlayer1" value="">
          <input type="hidden" id="teamPlayerId2" value="">
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;

      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: true }),
      });

      const preventDefault = jest.fn();
      const result = await validateTeamPlayerForm({ preventDefault });

      expect(result).toBe(false);
      expect(preventDefault).toHaveBeenCalled();
      expect(container.querySelector('#errorMsg').textContent).toBe(
        'Team already exists\nPlayer 1 not set\nPlayer 2 not set\nClub not set\n'
      );
    });

    it('maintains exact error message ordering with error check, omitted player 2, and empty clubId', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="Leigh">
          <input type="hidden" id="team_id" value="">
          <input type="text" id="teamPlayer1" value="">
          <input type="hidden" id="clubId" value="">
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;

      mockFetch.mockResolvedValueOnce({
        ok: false,
        status: 500,
      });

      const preventDefault = jest.fn();
      const result = await validateTeamPlayerForm({ preventDefault });

      expect(result).toBe(false);
      expect(preventDefault).toHaveBeenCalled();
      expect(container.querySelector('#errorMsg').textContent).toBe(
        'Error with team name check\nPlayer 1 not set\nClub not set\n'
      );
    });

    it('omits Player 2 validation when #teamPlayerId2 is not in DOM', async () => {
      container.innerHTML = `
        <form id="teamPlayerFrm">
          <input type="text" id="team" value="Leigh 1">
          <input type="hidden" id="team_id" value="5">
          <input type="text" id="teamPlayer1" value="Player One">
          <input type="hidden" id="clubId" value="10">
          <div id="errorMsg" style="display:none;"></div>
        </form>
      `;

      expect(await validateTeamPlayerForm()).toBe(true);
      const errorMsgEl = container.querySelector('#errorMsg');
      expect(errorMsgEl ? errorMsgEl.textContent : '').toBe('');
    });

    it('validates helper functions independently', async () => {
      await expect(checkTeamNameExists('', '')).resolves.toBe('Team name not set\n');
      await expect(checkTeamNameExists('Existing Team', '123')).resolves.toBe('');

      expect(checkRequiredPlayers('', '')).toBe('Player 1 not set\nPlayer 2 not set\n');
      expect(checkRequiredPlayers('Alice', '')).toBe('Player 2 not set\n');
      expect(checkRequiredPlayers('Alice', null)).toBe('');
      expect(checkRequiredPlayers('Alice', undefined)).toBe('');
      expect(checkRequiredPlayers(null, undefined)).toBe('Player 1 not set\n');

      expect(checkClubSelected('0')).toBe('Club not set\n');
      expect(checkClubSelected('')).toBe('Club not set\n');
      expect(checkClubSelected(null)).toBe('Club not set\n');
      expect(checkClubSelected(undefined)).toBe('Club not set\n');
      expect(checkClubSelected('10')).toBe('');

      const dummyDiv = document.createElement('div');
      dummyDiv.id = 'errorMsg';
      dummyDiv.style.display = 'none';
      container.appendChild(dummyDiv);
      const mockEvent = { preventDefault: jest.fn() };
      displayValidationErrorMessage('Test Error\n', mockEvent);
      expect(dummyDiv.style.display).toBe('');
      expect(dummyDiv.textContent).toBe('Test Error\n');
      expect(mockEvent.preventDefault).toHaveBeenCalled();
    });
  });
});
