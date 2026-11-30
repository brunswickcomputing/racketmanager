import { switchHomeAway } from '../../../../src/js/features/match/switch-home-away';
import { getAjaxUrl } from '../../../../src/js/config/ajax-config';
import { matchHeader } from '../../../../src/js/features/match/match-header';
import { handleAjaxError } from '../../../../src/js/features/ajax/handle-ajax-error';

jest.mock('../../../../src/js/config/ajax-config');
jest.mock('../../../../src/js/features/match/match-header');
jest.mock('../../../../src/js/features/ajax/handle-ajax-error');

describe('switchHomeAway', () => {
  let mockLink;
  let mockForm;
  const originalFetch = global.fetch;

  beforeEach(() => {
    // Set up DOM
    document.body.innerHTML = `
      <div id="matchOptionsAlert" style="display:none">
        <div id="alertMatchOptionsResponse"></div>
      </div>
      <div id="switchFixtureAlert" style="display:none">
        <div id="alertSwitchFixtureResponse"></div>
      </div>
      <form id="testForm">
        <input type="hidden" name="match_id" value="123" />
      </form>
    `;

    mockForm = document.getElementById('testForm');
    mockLink = { form: mockForm };

    getAjaxUrl.mockReturnValue('/wp-admin/admin-ajax.php');

    // Mock history.replaceState
    Object.defineProperty(window, 'history', {
      value: {
        replaceState: jest.fn()
      },
      writable: true
    });
  });

  afterEach(() => {
    global.fetch = originalFetch;
    jest.clearAllMocks();
  });

  test('should call fetch with correct parameters', async () => {
    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => ({ success: true, data: {} })
    });

    await switchHomeAway(mockLink);

    expect(global.fetch).toHaveBeenCalledWith(
      '/wp-admin/admin-ajax.php',
      expect.objectContaining({
        method: 'POST',
        body: expect.stringContaining('match_id=123')
      })
    );
    expect(global.fetch.mock.calls[0][1].body).toContain('action=racketmanager_switch_home_away');
  });

  test('should update URL and show success message on success', async () => {
    const response = {
      success: true,
      data: {
        msg: 'Teams switched successfully',
        link: 'https://example.com/new-url',
        match_id: 123
      }
    };

    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => response
    });

    await switchHomeAway(mockLink);

    // Verify alert
    const alert = document.getElementById('matchOptionsAlert');
    const alertText = document.getElementById('alertMatchOptionsResponse');
    expect(alert.style.display).not.toBe('none');
    expect(alert.classList.contains('alert--success')).toBe(true);
    expect(alertText.innerHTML).toBe('Teams switched successfully');

    // Verify history update
    expect(window.history.replaceState).toHaveBeenCalledWith('', document.title, 'https://example.com/new-url');

    // Verify matchHeader call
    expect(matchHeader).toHaveBeenCalledWith(123);
  });

  test('should catch and log error if matchHeader rejects', async () => {
    const error = new Error('Header refresh failed');
    matchHeader.mockRejectedValue(error);
    const consoleSpy = jest.spyOn(console, 'error').mockImplementation(() => {});

    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => ({
        success: true,
        data: {
          msg: 'Teams switched successfully',
          match_id: 123
        }
      })
    });

    await switchHomeAway(mockLink);

    expect(matchHeader).toHaveBeenCalledWith(123);
    expect(consoleSpy).toHaveBeenCalledWith(error);

    consoleSpy.mockRestore();
  });

  test('should handle error path', async () => {
    const response = { status: 500, statusText: 'Internal Server Error' };

    global.fetch = jest.fn().mockResolvedValue({
      ok: false,
      status: 500,
      statusText: 'Internal Server Error',
      json: async () => response
    });

    await switchHomeAway(mockLink);

    expect(handleAjaxError).toHaveBeenCalledWith(response, '#alertSwitchFixtureResponse', '#switchFixtureAlert');

    const alert = document.getElementById('switchFixtureAlert');
    expect(alert.style.display).not.toBe('none');
  });
});
