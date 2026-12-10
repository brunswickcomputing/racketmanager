/**
 * Tests for admin/functions.js: namespace exposure and activaTab behavior.
 */
describe('Admin functions: activaTab and namespace exposure', () => {
  let container;
  let tabShowSpy;

  beforeAll(async () => {
    // Mock window.bootstrap Tab API
    tabShowSpy = jest.fn();
    window.bootstrap = {
      Tab: {
        getOrCreateInstance: jest.fn((el) => ({
          show: () => tabShowSpy(el),
        })),
      },
    };

    window.ajaxurl = '/wp-admin/admin-ajax.php';
    window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'test-nonce' };
    await import('../../../src/js/admin/functions.js');
  });

  beforeEach(() => {
    tabShowSpy = jest.fn();
    window.bootstrap = {
      Tab: {
        getOrCreateInstance: jest.fn((el) => ({
          show: () => tabShowSpy(el),
        })),
      },
    };
    container = document.createElement('div');
    document.body.appendChild(container);
    tabShowSpy.mockClear();
  });

  afterEach(() => {
    document.body.removeChild(container);
  });

  it('exposes activaTab on the Racketmanager namespace and does not create bare globals', () => {
    expect(typeof window.Racketmanager).toBe('object');
    expect(typeof window.Racketmanager.activaTab).toBe('function');

    // Ensure no forbidden bare globals were attached to window / globalThis
    expect(window.activaTab).toBeUndefined();
    expect(globalThis.activaTab).toBeUndefined();
    expect(window.setIframeHeight).toBeUndefined();
    expect(globalThis.setIframeHeight).toBeUndefined();
  });

  it('switches matching tab buttons across nav styles when activaTab is called', () => {
    container.innerHTML = `
      <div class="navbar-nav">
        <button id="btn-nav" data-bs-target="#config">Config</button>
        <button data-bs-target="#other">Other</button>
      </div>
      <div class="nav-tabs">
        <button id="btn-tabs" data-bs-target="#config">Config</button>
      </div>
      <div class="nav-pills">
        <button id="btn-pills" data-bs-target="#config">Config</button>
      </div>
    `;

    window.Racketmanager.activaTab('config');

    expect(tabShowSpy).toHaveBeenCalledTimes(3);

    // Verify the buttons targeted by the calls
    const targetElements = tabShowSpy.mock.calls.map((call) => call[0]);
    expect(targetElements).toContain(document.getElementById('btn-nav'));
    expect(targetElements).toContain(document.getElementById('btn-tabs'));
    expect(targetElements).toContain(document.getElementById('btn-pills'));
  });

  it('does not require jQuery to load or execute', async () => {
    const originalJQuery = global.jQuery;
    const originalWindowJQuery = window.jQuery;
    try {
      delete global.jQuery;
      delete window.jQuery;
      jest.resetModules();
      await expect(import('../../../src/js/admin/functions.js')).resolves.toBeDefined();
    } finally {
      global.jQuery = originalJQuery;
      window.jQuery = originalWindowJQuery;
      jest.resetModules();
    }
  });

  it('falls back to element click when bootstrap Tab is not available', () => {
    const origBootstrap = window.bootstrap;
    try {
      delete window.bootstrap;
      container.innerHTML = `
        <div class="nav-tabs">
          <button id="btn-click" data-bs-target="#config">Config</button>
        </div>
      `;
      const btn = document.getElementById('btn-click');
      const clickSpy = jest.spyOn(btn, 'click');

      window.Racketmanager.activaTab('config');
      expect(clickSpy).toHaveBeenCalled();
    } finally {
      window.bootstrap = origBootstrap;
    }
  });

  it('supports bootstrap.Tab constructor when getOrCreateInstance is not present', () => {
    const origBootstrap = window.bootstrap;
    const ctorShowSpy = jest.fn();
    try {
      window.bootstrap = {
        Tab: function (el) {
          return { show: () => ctorShowSpy(el) };
        },
      };
      container.innerHTML = `
        <div class="nav-tabs">
          <button id="btn-ctor" data-bs-target="#config">Config</button>
        </div>
      `;
      window.Racketmanager.activaTab('config');
      expect(ctorShowSpy).toHaveBeenCalledWith(document.getElementById('btn-ctor'));
    } finally {
      window.bootstrap = origBootstrap;
    }
  });

  it('does nothing when tab argument is missing or elements not found', () => {
    expect(() => window.Racketmanager.activaTab()).not.toThrow();
    expect(() => window.Racketmanager.activaTab('')).not.toThrow();
    expect(() => window.Racketmanager.activaTab('non-existent')).not.toThrow();
  });

  it('preserves existing window.Racketmanager object', async () => {
    const origRM = window.Racketmanager;
    window.Racketmanager = { customProp: 42 };
    try {
      jest.resetModules();
      await import('../../../src/js/admin/functions.js');
      expect(window.Racketmanager.customProp).toBe(42);
      expect(typeof window.Racketmanager.activaTab).toBe('function');
    } finally {
      window.Racketmanager = origRM;
    }
  });

  it('registers on DOMContentLoaded if document.readyState is loading', async () => {
    let handler;
    const addEventListenerSpy = jest.spyOn(document, 'addEventListener');
    const originalReadyState = document.readyState;
    try {
      Object.defineProperty(document, 'readyState', {
        value: 'loading',
        configurable: true,
      });

      jest.resetModules();
      await import('../../../src/js/admin/functions.js');

      expect(addEventListenerSpy).toHaveBeenCalledWith('DOMContentLoaded', expect.any(Function));
      handler = addEventListenerSpy.mock.calls.find((call) => call[0] === 'DOMContentLoaded')?.[1];
      if (handler) {
        expect(() => handler()).not.toThrow();
      }
    } finally {
      addEventListenerSpy.mockRestore();
      Object.defineProperty(document, 'readyState', {
        value: originalReadyState,
        configurable: true,
      });
    }
  });

  it('executes immediately without attaching DOMContentLoaded when readyState is complete', async () => {
    const addEventListenerSpy = jest.spyOn(document, 'addEventListener');
    const originalReadyState = document.readyState;
    try {
      Object.defineProperty(document, 'readyState', {
        value: 'complete',
        configurable: true,
      });
      addEventListenerSpy.mockClear();
      jest.resetModules();
      await import('../../../src/js/admin/functions.js');
      const dclCalls = addEventListenerSpy.mock.calls.filter((c) => c[0] === 'DOMContentLoaded');
      expect(dclCalls.length).toBe(0);
    } finally {
      addEventListenerSpy.mockRestore();
      Object.defineProperty(document, 'readyState', {
        value: originalReadyState,
        configurable: true,
      });
    }
  });

  it('runs initSeasonCalculations on DOMContentLoaded when loading and populates uncalculated league fields', async () => {
    container.innerHTML = `
      <input type="text" id="competitionType" value="league">
      <input type="date" id="dateStart" value="2026-06-01">
      <input type="date" id="dateEnd" value="">
      <input type="number" id="round_length" value="7">
      <input type="number" id="filler_weeks" value="0">
      <input type="number" id="home_away_diff" value="0">
      <input type="number" id="max_teams" value="6">
      <input type="checkbox" id="homeAwayTrue" checked>
      <input type="number" id="num_match_days" value="0">
    `;

    const addEventListenerSpy = jest.spyOn(document, 'addEventListener');
    const originalReadyState = document.readyState;
    try {
      Object.defineProperty(document, 'readyState', {
        value: 'loading',
        configurable: true,
      });

      jest.resetModules();
      await import('../../../src/js/admin/functions.js');

      const dclHandler = addEventListenerSpy.mock.calls.find((call) => call[0] === 'DOMContentLoaded')?.[1];
      expect(typeof dclHandler).toBe('function');

      // Before DOMContentLoaded fires, fields remain empty/0
      expect(document.getElementById('num_match_days').value).toBe('0');
      expect(document.getElementById('dateEnd').value).toBe('');

      // Dispatch DOMContentLoaded / invoke onReady
      dclHandler();

      expect(document.getElementById('num_match_days').value).toBe('10');
      expect(document.getElementById('dateEnd').value).toBe('2026-08-09');
    } finally {
      addEventListenerSpy.mockRestore();
      Object.defineProperty(document, 'readyState', {
        value: originalReadyState,
        configurable: true,
      });
    }
  });

  it('runs initializeActivateTab on DOMContentLoaded and activates data-action="activate-tab" markers', async () => {
    container.innerHTML = `
      <div class="nav-tabs">
        <button id="admin-target-tab" data-bs-target="#admin-pane">Admin Tab</button>
      </div>
      <div class="tab-content">
        <div id="admin-pane" class="tab-pane fade">Admin Pane</div>
      </div>
      <div data-action="activate-tab" data-tabid="admin-pane"></div>
    `;

    const addEventListenerSpy = jest.spyOn(document, 'addEventListener');
    const originalReadyState = document.readyState;
    try {
      Object.defineProperty(document, 'readyState', {
        value: 'loading',
        configurable: true,
      });

      jest.resetModules();
      await import('../../../src/js/admin/functions.js');

      const dclHandler = addEventListenerSpy.mock.calls.find((call) => call[0] === 'DOMContentLoaded')?.[1];
      expect(typeof dclHandler).toBe('function');

      dclHandler();

      expect(tabShowSpy).toHaveBeenCalled();
      const targetElements = tabShowSpy.mock.calls.map((call) => call[0]);
      expect(targetElements).toContain(document.getElementById('admin-target-tab'));
    } finally {
      addEventListenerSpy.mockRestore();
      Object.defineProperty(document, 'readyState', {
        value: originalReadyState,
        configurable: true,
      });
    }
  });
});
