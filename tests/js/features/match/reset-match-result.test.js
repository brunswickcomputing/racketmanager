import { resetMatchResult } from '../../../../src/js/features/match/reset-match-result';
import { getAjaxUrl } from '../../../../src/js/config/ajax-config';
import { matchHeader } from '../../../../src/js/features/match/match-header';
import { handleAjaxError } from '../../../../src/js/features/ajax/handle-ajax-error';
import { resetMatchScoresByFormId } from '../../../../src/js/features/match/reset-match-scores';

jest.mock('../../../../src/js/config/ajax-config');
jest.mock('../../../../src/js/features/match/match-header');
jest.mock('../../../../src/js/features/ajax/handle-ajax-error');
jest.mock('../../../../src/js/features/match/reset-match-scores');

describe('resetMatchResult', () => {
  let mockLink;
  let mockForm;
  const originalFetch = global.fetch;

  beforeEach(() => {
    document.body.innerHTML = `
      <div id="matchAlert" style="display:none"><div id="matchAlertResponse"></div></div>
      <div id="matchOptionsAlert" style="display:none"><div id="alertMatchOptionsResponse"></div></div>
      <div id="matchResetAlert" style="display:none"><div id="alertMatchResetResponse"></div></div>
      <form id="resetForm">
        <input type="hidden" name="match_id" value="456" />
      </form>
      <div id="match-view"></div>
    `;

    mockForm = document.getElementById('resetForm');
    mockLink = { form: mockForm };

    getAjaxUrl.mockReturnValue('/wp-admin/admin-ajax.php');

    Object.defineProperty(window, 'history', {
      value: { replaceState: jest.fn() },
      writable: true
    });
  });

  afterEach(() => {
    global.fetch = originalFetch;
    jest.clearAllMocks();
  });

  test('should call fetch with reset action', async () => {
    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => ({ success: true, data: {} })
    });

    await resetMatchResult(mockLink);

    expect(global.fetch).toHaveBeenCalledWith(
      '/wp-admin/admin-ajax.php',
      expect.objectContaining({
        method: 'POST',
        body: expect.stringContaining('action=racketmanager_reset_fixture_result'),
      })
    );
    expect(global.fetch.mock.calls[0][1].body).toContain('match_id=456');
  });

  test('should handle success and update UI', async () => {
    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => ({
        success: true,
        data: {
          msg: 'Reset successful',
          link: 'https://example.com/reset-link',
          match_id: 456,
          modal: 'testModal'
        }
      })
    });

    await resetMatchResult(mockLink, false);

    const alert = document.getElementById('matchOptionsAlert');
    expect(alert.style.display).not.toBe('none');
    expect(document.getElementById('alertMatchOptionsResponse').innerHTML).toBe('Reset successful');
    
    expect(window.history.replaceState).toHaveBeenCalledWith('', document.title, 'https://example.com/reset-link');
    expect(matchHeader).toHaveBeenCalledWith(456);
    expect(resetMatchScoresByFormId).toHaveBeenCalledWith('match-view');
  });

  test('should use tournament alerts when isTournament is true', async () => {
    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => ({
        success: true,
        data: { msg: 'Tournament Reset', match_id: 456 }
      })
    });

    await resetMatchResult(mockLink, true);

    expect(document.getElementById('matchAlert').style.display).not.toBe('none');
    expect(document.getElementById('matchAlertResponse').innerHTML).toBe('Tournament Reset');
  });
});
