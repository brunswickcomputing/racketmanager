import { matchHeader } from '../../../../src/js/features/match/match-header';

describe('matchHeader', () => {
  const originalFetch = global.fetch;

  beforeEach(() => {
    document.body.innerHTML = `
      <div id="match-header">Old Header Content</div>
      <div id="headerResponse" style="display:none;">
        <div id="headerResponseText"></div>
      </div>
    `;
  });

  afterEach(() => {
    global.fetch = originalFetch;
    jest.clearAllMocks();
  });

  test('calls fetch and updates header on success and dispatches rm:content-loaded', async () => {
    const contentLoadedListener = jest.fn();
    document.addEventListener('rm:content-loaded', contentLoadedListener);

    global.fetch = jest.fn().mockResolvedValue({
      ok: true,
      json: async () => ({ success: true, data: 'New Header HTML' })
    });

    await matchHeader(456, true);

    expect(global.fetch).toHaveBeenCalledTimes(1);
    const [url, options] = global.fetch.mock.calls[0];
    expect(options.method).toBe('POST');
    expect(options.body).toContain('match_id=456');
    expect(options.body).toContain('edit_mode=true');
    expect(options.body).toContain('action=racketmanager_update_fixture_header');

    expect(document.getElementById('match-header').innerHTML).toBe('New Header HTML');
    expect(document.getElementById('match-header').style.display).not.toBe('none');
    expect(contentLoadedListener).toHaveBeenCalledTimes(1);
    expect(contentLoadedListener.mock.calls[0][0].target).toBe(document.getElementById('match-header'));

    document.removeEventListener('rm:content-loaded', contentLoadedListener);
  });

  test('handles error and shows alert', async () => {
    const consoleSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
    try {
      global.fetch = jest.fn().mockResolvedValue({
        ok: false,
        status: 400,
        statusText: 'Bad Request',
        json: async () => ({ success: false, data: { msg: 'Header refresh failed' } })
      });

      await matchHeader(456);

      expect(document.getElementById('headerResponse').style.display).not.toBe('none');
      expect(document.getElementById('headerResponseText').innerHTML).toBe('Header refresh failed');
    } finally {
      consoleSpy.mockRestore();
    }
  });
});
