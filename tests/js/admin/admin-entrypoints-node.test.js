/**
 * @jest-environment node
 */

describe('Admin entrypoints in Node (SSR / non-browser environment)', () => {
  it('handles functions.js when document is undefined', async () => {
    const origWindow = global.window;
    try {
      global.window = {};
      jest.resetModules();
      await import('../../../src/js/admin/functions.js');
      expect(typeof global.window.Racketmanager.activaTab).toBe('function');
      const activaTab = global.window.Racketmanager.activaTab;
      delete global.window;
      expect(() => activaTab('tab-name')).not.toThrow();
    } finally {
      if (origWindow !== undefined) global.window = origWindow;
      else delete global.window;
    }
  });

  it('handles ajax.js entrypoint when document is undefined', async () => {
    const origWindow = global.window;
    try {
      global.window = {};
      jest.resetModules();
      await expect(import('../../../src/js/admin/ajax.js')).resolves.toBeDefined();
    } finally {
      if (origWindow !== undefined) global.window = origWindow;
      else delete global.window;
    }
  });

  it('handles draggable.js entrypoint when document is undefined', async () => {
    jest.resetModules();
    await expect(import('../../../src/js/admin/draggable.js')).resolves.toBeDefined();
  });

  it('handles utils.js entrypoint when document is undefined', async () => {
    const origWindow = global.window;
    try {
      global.window = {};
      jest.resetModules();
      await expect(import('../../../src/js/admin/utils.js')).resolves.toBeDefined();
    } finally {
      if (origWindow !== undefined) global.window = origWindow;
      else delete global.window;
    }
  });

  it('handles admin-ajax.js SSR window guards in Node environment', async () => {
    expect(typeof window).toBe('undefined');
    const adminAjax = await import('../../../src/js/admin/features/ajax/admin-ajax.js');
    expect(adminAjax).toBeDefined();

    jest.useFakeTimers();
    const mockNotify = {
      style: { display: '' },
      className: '',
      textContent: '',
      innerHTML: '',
      classList: { remove: jest.fn(), add: jest.fn() },
    };
    const mockDoc = {
      getElementById: () => mockNotify,
    };
    global.document = mockDoc;
    let mockFetch;

    try {
      // test postAdminAjax SSR branch when window is undefined
      delete global.window;
      expect(() => adminAjax.setTournamentOpenDate()).not.toThrow();
      expect(() => adminAjax.sendFixtures()).not.toThrow();

      // test emailConstitution SSR branch
      mockFetch = jest.fn().mockResolvedValue({
        ok: true,
        json: async () => ({ data: 'Email sent' }),
      });
      global.window = {
        fetch: mockFetch,
        ajax_var: { url: '/admin-ajax.php', ajax_nonce: 'xyz' },
      };
      global.fetch = mockFetch;
      await adminAjax.emailConstitution(null, 1);
      expect(mockNotify.style.display).toBe('');
      jest.advanceTimersByTime(10400);
      expect(mockNotify.style.display).toBe('none');

      // test notifyTeams SSR branch
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: { message: 'Teams notified' } }),
      });
      await adminAjax.notifyTeams(10);
      expect(mockNotify.style.display).toBe('');
      jest.advanceTimersByTime(10400);
      expect(mockNotify.style.display).toBe('none');

      // test saveAddPoints SSR branch
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: 'ok' }),
      });
      const reloadPage = jest.fn();
      await adminAjax.saveAddPoints('3', 10, reloadPage);
      expect(reloadPage).toHaveBeenCalled();

      // test setTournamentOpenDate and fadeOutNotification SSR branches
      mockNotify.style.display = 'block';
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: { msg: 'Date updated', date_open: '2026-01-01', date_closing: '2026-02-01', date_withdraw: '2026-02-02' } }),
      });
      await adminAjax.setTournamentOpenDate();
      expect(mockNotify.style.display).toBe('');
      expect(mockNotify.classList.add).toHaveBeenCalledWith('alert--success');
      jest.advanceTimersByTime(10400);
      expect(mockNotify.style.display).toBe('none');
    } finally {
      delete global.document;
      delete global.window;
      delete global.fetch;
      jest.useRealTimers();
    }
  });
});
