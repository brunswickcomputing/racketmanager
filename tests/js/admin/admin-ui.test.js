/**
 * Tests for admin UI widgets: player club popovers, go-top, sortable tables, and misc setup.
 * Covers native Bootstrap 5 components, native HTML5 drag and drop, and Fetch API.
 */
import {
  showPlayerClubs,
  initTooltips,
  disposeTooltips,
  initPopovers,
  disposePopovers,
  initGoTop,
  initStandingsSortable,
  disposeStandingsSortable,
  updateRowRanks,
  initMiscellaneousUI,
  initAdminUI,
} from '../../../src/js/admin/features/ui/admin-ui.js';

describe('Admin feature: admin-ui', () => {
  const originalScrollTo = window.scrollTo;
  const originalFetch = global.fetch;
  let container;
  let scrollPosition = 0;
  let mockFetch;

  beforeAll(() => {
    Object.defineProperty(window, 'scrollY', { configurable: true, get: () => scrollPosition });
  });

  beforeEach(() => {
    window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'test-nonce-123' };
    mockFetch = jest.fn();
    global.fetch = mockFetch;

    container = document.createElement('div');
    document.body.appendChild(container);
  });

  afterEach(() => {
    document.body.removeChild(container);
    scrollPosition = 0;
    delete document.documentElement.scrollTop;
    window.scrollTo = originalScrollTo;
    global.fetch = originalFetch;
    delete window.bootstrap;
    jest.clearAllMocks();
  });

  describe('showPlayerClubs', () => {
    const makeLink = (id = 'player_12') => {
      const link = document.createElement('a');
      link.id = id;
      return link;
    };

    it('posts the player id, action, and nonce with an async fetch request', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: [] }),
      });

      const res = await showPlayerClubs(makeLink());
      expect(res).toBe('Player not linked to clubs');

      expect(mockFetch).toHaveBeenCalledTimes(1);
      const [url, options] = mockFetch.mock.calls[0];
      expect(url).toBe('/wp-admin/admin-ajax.php');
      expect(options.method).toBe('POST');
      expect(options.headers['Content-Type']).toContain('application/x-www-form-urlencoded');

      const params = new URLSearchParams(options.body);
      expect(params.get('player')).toBe('12');
      expect(params.get('action')).toBe('racketmanager_get_player_clubs');
      expect(params.get('security')).toBe('test-nonce-123');
    });

    it('lists club names separated by line breaks', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: [{ name: 'Club A' }, { name: 'Club B' }] }),
      });

      const res = await showPlayerClubs(makeLink());
      expect(res).toBe('Club A<br />Club B<br />');
    });

    it('reports that the player is not linked to clubs when the list is empty', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: [] }),
      });

      const res = await showPlayerClubs(makeLink());
      expect(res).toBe('Player not linked to clubs');
    });

    it('escapes HTML special characters in club names to prevent XSS', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: [{ name: '<script>alert("xss")</script>' }, { name: 'Fish & Chips <Club>' }] }),
      });

      const res = await showPlayerClubs(makeLink());
      expect(res).toBe('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;<br />Fish &amp; Chips &lt;Club&gt;<br />');
    });

    it('formats error message and reason list from response data', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Bad Request',
        json: async () => ({ data: ['Not allowed', ['Reason 1', 'Reason 2']] }),
      });

      const res = await showPlayerClubs(makeLink());
      expect(res).toBe('Not allowed<br />Reason 1<br />Reason 2');
    });

    it('escapes HTML special characters in error messages and reason lists', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Forbidden',
        json: async () => ({ data: ['<b onmouseover=alert(1)>Error</b>', ['<script>xss()</script>']] }),
      });

      const res = await showPlayerClubs(makeLink());
      expect(res).toBe('&lt;b onmouseover=alert(1)&gt;Error&lt;/b&gt;<br />&lt;script&gt;xss()&lt;/script&gt;');
    });

    it('falls back to statusText when no JSON data is present on error', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Forbidden',
        json: async () => {
          throw new Error('invalid json');
        },
      });

      const res = await showPlayerClubs(makeLink());
      expect(res).toBe('Forbidden');
    });

    it('handles network errors gracefully without throwing', async () => {
      mockFetch.mockRejectedValueOnce(new TypeError('Failed to fetch'));

      const res = await showPlayerClubs(makeLink());
      expect(res).toBe('Failed to fetch');
    });

    it('returns empty string when fetch is unavailable', async () => {
      delete global.fetch;
      const res = await showPlayerClubs(makeLink());
      expect(res).toBe('');
    });

    it('still requests clubs with undefined player when link is null or lacks id', async () => {
      mockFetch.mockResolvedValue({
        ok: true,
        json: async () => ({ data: [{ name: 'Club A' }] }),
      });

      const res1 = await showPlayerClubs(null);
      expect(res1).toBe('Club A<br />');
      const params1 = new URLSearchParams(mockFetch.mock.calls[0][1].body);
      expect(params1.has('player')).toBe(false);

      const res2 = await showPlayerClubs({});
      expect(res2).toBe('Club A<br />');
      const params2 = new URLSearchParams(mockFetch.mock.calls[1][1].body);
      expect(params2.has('player')).toBe(false);
    });

    it('handles null or missing response data in success callback', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => null,
      });
      expect(await showPlayerClubs(makeLink())).toBe('Player not linked to clubs');

      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({}),
      });
      expect(await showPlayerClubs(makeLink())).toBe('Player not linked to clubs');

      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: null }),
      });
      expect(await showPlayerClubs(makeLink())).toBe('Player not linked to clubs');
    });

    it('handles club items with missing or empty name', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: [{ name: 'Club A' }, {}, { name: '' }] }),
      });
      expect(await showPlayerClubs(makeLink())).toBe('Club A<br /><br /><br />');
    });

    it('handles non-array error data or missing statusText', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Bad Request',
        json: async () => ({ data: 'string error' }),
      });
      expect(await showPlayerClubs(makeLink())).toBe('Bad Request');

      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: '',
        json: async () => ({ data: null }),
      });
      expect(await showPlayerClubs(makeLink())).toBe('');
    });

    it('handles error response with empty first item and non-array second item', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Error',
        json: async () => ({ data: ['', ['Detailed reason']] }),
      });
      expect(await showPlayerClubs(makeLink())).toBe('<br />Detailed reason');

      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Error',
        json: async () => ({ data: ['Base error', 'not an array'] }),
      });
      expect(await showPlayerClubs(makeLink())).toBe('Base error');
    });

    it('does not format non-string error or club values as [object Object]', async () => {
      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: [{ name: { unexpected: 'object' } }] }),
      });
      expect(await showPlayerClubs(makeLink())).toBe('<br />');

      mockFetch.mockResolvedValueOnce({
        ok: false,
        statusText: 'Error',
        json: async () => ({ data: [{ errorObj: true }, [{ reasonObj: true }]] }),
      });
      expect(await showPlayerClubs(makeLink())).toBe('<br />');
    });
  });

  describe('initGoTop', () => {
    const renderGoTop = () => {
      container.innerHTML = `<a class="go-top" href="#"><span class="icon">top</span></a>`;
      return {
        button: container.querySelector('.go-top'),
        icon: container.querySelector('.icon'),
      };
    };

    it('toggles show class on go-top elements based on scroll position', () => {
      const { button } = renderGoTop();
      initGoTop();

      scrollPosition = 801;
      window.dispatchEvent(new Event('scroll'));
      expect(button.classList.contains('show')).toBe(true);

      scrollPosition = 800;
      window.dispatchEvent(new Event('scroll'));
      expect(button.classList.contains('show')).toBe(false);
    });

    it('falls back to document.documentElement.scrollTop when window.scrollY is 0', () => {
      const { button } = renderGoTop();
      initGoTop();
      scrollPosition = 0;
      Object.defineProperty(document.documentElement, 'scrollTop', { configurable: true, value: 850 });

      window.dispatchEvent(new Event('scroll'));
      expect(button.classList.contains('show')).toBe(true);

      Object.defineProperty(document.documentElement, 'scrollTop', { configurable: true, value: 300 });
      window.dispatchEvent(new Event('scroll'));
      expect(button.classList.contains('show')).toBe(false);
    });

    it('smooth scrolls to top using native window.scrollTo on click', () => {
      const { icon } = renderGoTop();
      window.scrollTo = jest.fn();
      initGoTop();

      icon.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
      expect(window.scrollTo).toHaveBeenCalledWith({ top: 0, behavior: 'smooth' });
    });

    it('handles click events when target lacks closest method', () => {
      renderGoTop();
      initGoTop();
      const event = new MouseEvent('click', { bubbles: true, cancelable: true });
      Object.defineProperty(event, 'target', { value: {} });

      expect(() => document.dispatchEvent(event)).not.toThrow();
      expect(event.defaultPrevented).toBe(false);
    });

    it('handles click gracefully when window.scrollTo is not a function', () => {
      const { icon } = renderGoTop();
      window.scrollTo = undefined;
      initGoTop();

      const event = new MouseEvent('click', { bubbles: true, cancelable: true });
      expect(() => icon.dispatchEvent(event)).not.toThrow();
      expect(event.defaultPrevented).toBe(true);
    });

    it('cleans up previous listeners on reinit without leaking duplicate listeners', () => {
      const { button } = renderGoTop();
      window.scrollTo = jest.fn();

      initGoTop();
      initGoTop();

      button.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
      expect(window.scrollTo).toHaveBeenCalledTimes(1);
    });
  });

  describe('initStandingsSortable', () => {
    it('sets draggable="true" and move cursor on table rows and sortable elements', () => {
      container.innerHTML = `
        <table class="table">
          <tbody class="standings-table sortable">
            <tr id="row-1"><td>Team 1</td></tr>
            <tr id="row-2"><td>Team 2</td></tr>
          </tbody>
        </table>
        <div class="sortable">other</div>
      `;

      initStandingsSortable(container);

      const rows = container.querySelectorAll('.standings-table.sortable tr');
      rows.forEach((row) => {
        expect(row.getAttribute('draggable')).toBe('true');
        expect(row.style.cursor).toBe('move');
      });
      expect(container.querySelector('div.sortable').style.cursor).toBe('move');
    });

    it('reorders rows downwards on dragover and updates rank inputs on drop', () => {
      container.innerHTML = `
        <table>
          <tbody class="standings-table sortable">
            <tr id="row-1">
              <td>Team 1</td>
              <td><input class="rank-input" value="1"></td>
            </tr>
            <tr id="row-2">
              <td>Team 2</td>
              <td><input class="rank-input" value="2"></td>
            </tr>
            <tr id="row-3">
              <td>Team 3</td>
              <td><input class="rank-input" value="3"></td>
            </tr>
          </tbody>
        </table>
      `;

      initStandingsSortable(container);

      const tbody = container.querySelector('.standings-table.sortable');
      const row1 = container.querySelector('#row-1');
      const row3 = container.querySelector('#row-3');

      const dataTransfer = {
        setData: jest.fn(),
        effectAllowed: '',
        dropEffect: '',
      };

      // dragstart on row-1
      const dragStartEvt = new Event('dragstart', { bubbles: true, cancelable: true });
      dragStartEvt.dataTransfer = dataTransfer;
      row1.dispatchEvent(dragStartEvt);
      expect(row1.classList.contains('dragging')).toBe(true);

      // dragover on row-3 (downward)
      const dragOverEvt = new Event('dragover', { bubbles: true, cancelable: true });
      dragOverEvt.dataTransfer = dataTransfer;
      row3.dispatchEvent(dragOverEvt);

      // DOM order should move row-1 after row-3
      const childrenAfterDragOver = Array.from(tbody.children).map((r) => r.id);
      expect(childrenAfterDragOver).toEqual(['row-2', 'row-3', 'row-1']);

      // drop on tbody
      const dropEvt = new Event('drop', { bubbles: true, cancelable: true });
      tbody.dispatchEvent(dropEvt);

      // dragend
      const dragEndEvt = new Event('dragend', { bubbles: true });
      row1.dispatchEvent(dragEndEvt);
      expect(row1.classList.contains('dragging')).toBe(false);

      // Rank inputs should be updated to match new order (1, 2, 3)
      const ranks = Array.from(tbody.querySelectorAll('input.rank-input')).map((i) => i.value);
      expect(ranks).toEqual(['1', '2', '3']);
    });

    it('reorders rows upwards on dragover and updates rank inputs on drop', () => {
      container.innerHTML = `
        <table>
          <tbody class="standings-table sortable">
            <tr id="row-1"><td>Team 1</td><td><input class="rank-input" value="1"></td></tr>
            <tr id="row-2"><td>Team 2</td><td><input class="rank-input" value="2"></td></tr>
            <tr id="row-3"><td>Team 3</td><td><input class="rank-input" value="3"></td></tr>
          </tbody>
        </table>
      `;

      initStandingsSortable(container);

      const tbody = container.querySelector('.standings-table.sortable');
      const row1 = container.querySelector('#row-1');
      const row3 = container.querySelector('#row-3');

      const dataTransfer = { setData: jest.fn(), effectAllowed: '', dropEffect: '' };

      // dragstart on row-3
      const dragStartEvt = new Event('dragstart', { bubbles: true, cancelable: true });
      dragStartEvt.dataTransfer = dataTransfer;
      row3.dispatchEvent(dragStartEvt);

      // dragover on row-1 (upward)
      const dragOverEvt = new Event('dragover', { bubbles: true, cancelable: true });
      dragOverEvt.dataTransfer = dataTransfer;
      row1.dispatchEvent(dragOverEvt);

      // DOM order should place row-3 before row-1
      const childrenAfterDragOver = Array.from(tbody.children).map((r) => r.id);
      expect(childrenAfterDragOver).toEqual(['row-3', 'row-1', 'row-2']);

      // drop
      tbody.dispatchEvent(new Event('drop', { bubbles: true, cancelable: true }));
      row3.dispatchEvent(new Event('dragend', { bubbles: true }));

      const ranks = Array.from(tbody.querySelectorAll('input.rank-input')).map((i) => i.value);
      expect(ranks).toEqual(['1', '2', '3']);
    });

    it('restores original row order if drag ends without drop', () => {
      container.innerHTML = `
        <table>
          <tbody class="standings-table sortable">
            <tr id="row-1"><td>Team 1</td></tr>
            <tr id="row-2"><td>Team 2</td></tr>
          </tbody>
        </table>
      `;

      initStandingsSortable(container);

      const tbody = container.querySelector('.standings-table.sortable');
      const row1 = container.querySelector('#row-1');
      const row2 = container.querySelector('#row-2');

      const dataTransfer = { setData: jest.fn() };
      const dragStartEvt = new Event('dragstart', { bubbles: true, cancelable: true });
      dragStartEvt.dataTransfer = dataTransfer;
      row1.dispatchEvent(dragStartEvt);

      const dragOverEvt = new Event('dragover', { bubbles: true, cancelable: true });
      row2.dispatchEvent(dragOverEvt);

      expect(Array.from(tbody.children).map((r) => r.id)).toEqual(['row-2', 'row-1']);

      // dragend without drop
      row1.dispatchEvent(new Event('dragend', { bubbles: true }));

      // initial order restored
      expect(Array.from(tbody.children).map((r) => r.id)).toEqual(['row-1', 'row-2']);
    });

    it('does not initiate drag if an interactive input/select/button is clicked', () => {
      container.innerHTML = `
        <table>
          <tbody class="standings-table sortable">
            <tr id="row-1"><td><input type="checkbox" id="chk-1"></td></tr>
          </tbody>
        </table>
      `;

      initStandingsSortable(container);
      const chk = container.querySelector('#chk-1');
      const row = container.querySelector('#row-1');

      const dataTransfer = { setData: jest.fn() };
      const dragStartEvt = new Event('dragstart', { bubbles: true, cancelable: true });
      dragStartEvt.dataTransfer = dataTransfer;
      chk.dispatchEvent(dragStartEvt);

      expect(row.classList.contains('dragging')).toBe(false);
      expect(dragStartEvt.defaultPrevented).toBe(true);
    });

    it('does not initiate row drag when mousedown occurs on an interactive descendant in realistic browser event order', () => {
      container.innerHTML = `
        <table>
          <tbody class="standings-table sortable">
            <tr id="row-1">
              <td><input type="text" id="text-input" value="test"></td>
              <td><select id="sel-1"><option>1</option></select></td>
              <td><button id="btn-1">Action</button></td>
              <td><textarea id="txt-1">Notes</textarea></td>
            </tr>
          </tbody>
        </table>
      `;

      initStandingsSortable(container);
      const row = container.querySelector('#row-1');
      const textInput = container.querySelector('#text-input');
      const selectEl = container.querySelector('#sel-1');
      const buttonEl = container.querySelector('#btn-1');
      const textareaEl = container.querySelector('#txt-1');

      for (const el of [textInput, selectEl, buttonEl, textareaEl]) {
        // Step 1: Real browser fires pointerdown/mousedown on the control itself
        el.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true }));
        el.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));

        // Step 2: Browser attempts dragstart on the draggable <tr>
        const dragStartEvt = new Event('dragstart', { bubbles: true, cancelable: true });
        dragStartEvt.dataTransfer = { setData: jest.fn() };
        row.dispatchEvent(dragStartEvt);

        expect(dragStartEvt.defaultPrevented).toBe(true);
        expect(row.classList.contains('dragging')).toBe(false);
      }
    });

    it('sets draggable="false" on anchors and allows row dragging when grabbing team name link', () => {
      container.innerHTML = `
        <table>
          <tbody class="standings-table sortable">
            <tr id="row-1">
              <td><a href="/team/1" id="team-link">Westcliff 1</a></td>
            </tr>
          </tbody>
        </table>
      `;

      initStandingsSortable(container);
      const row = container.querySelector('#row-1');
      const link = container.querySelector('#team-link');

      // Anchor should have draggable="false" to prevent native link URL dragging
      expect(link.getAttribute('draggable')).toBe('false');

      // Step 1: Mousedown on the team link
      link.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true }));
      link.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));

      // Step 2: Dragstart fires on the row
      const dragStartEvt = new Event('dragstart', { bubbles: true, cancelable: true });
      dragStartEvt.dataTransfer = { setData: jest.fn(), effectAllowed: '' };
      row.dispatchEvent(dragStartEvt);

      expect(dragStartEvt.defaultPrevented).toBe(false);
      expect(row.classList.contains('dragging')).toBe(true);
    });

    it('cleans up and reattaches listeners cleanly on reinit', () => {
      container.innerHTML = `
        <table>
          <tbody class="standings-table sortable">
            <tr id="row-1"><td>Team 1</td></tr>
          </tbody>
        </table>
      `;

      initStandingsSortable(container);
      initStandingsSortable(container);

      disposeStandingsSortable(container);
      const row1 = container.querySelector('#row-1');
      row1.dispatchEvent(new Event('dragstart', { bubbles: true }));
      expect(row1.classList.contains('dragging')).toBe(false);
    });

    it('updateRowRanks updates alternating row classes', () => {
      container.innerHTML = `
        <table>
          <tbody class="standings-table sortable">
            <tr class="alternate"><td>1</td></tr>
            <tr><td>2</td></tr>
          </tbody>
        </table>
      `;
      const tbody = container.querySelector('tbody');
      updateRowRanks(tbody);

      const rows = tbody.querySelectorAll('tr');
      expect(rows[0].classList.contains('alternate')).toBe(false);
      expect(rows[1].classList.contains('alternate')).toBe(true);
    });
  });

  describe('initMiscellaneousUI', () => {
    it('hides top links, disables rank inputs, and sets js-active to 1', () => {
      container.innerHTML = `
        <a class="top-link" href="#">Top</a>
        <input class="rank-input" value="3">
        <div id="teams-filter"><input class="js-active" value="0"></div>
      `;

      initMiscellaneousUI(container);
      expect(container.querySelector('.top-link').style.display).toBe('none');
      expect(container.querySelector('input.rank-input').disabled).toBe(true);
      expect(container.querySelector('#teams-filter > input.js-active').value).toBe('1');
    });
  });

  describe('bootstrap widgets', () => {
    let mockTooltipInstance;
    let mockPopoverInstance;

    beforeEach(() => {
      mockTooltipInstance = { dispose: jest.fn() };
      mockPopoverInstance = {
        dispose: jest.fn(),
        setContent: jest.fn(),
        tip: document.createElement('div'),
      };

      const TooltipMock = jest.fn(() => mockTooltipInstance);
      TooltipMock.getInstance = jest.fn(() => null);

      const PopoverMock = jest.fn((el, opts) => {
        mockPopoverInstance.el = el;
        mockPopoverInstance.opts = opts;
        return mockPopoverInstance;
      });
      PopoverMock.getInstance = jest.fn(() => null);

      window.bootstrap = {
        Tooltip: TooltipMock,
        Popover: PopoverMock,
      };
    });

    it('initialises native Tooltip on [data-bs-toggle="tooltip"] elements', () => {
      container.innerHTML = `
        <button data-bs-toggle="tooltip" title="Sample tooltip">Hover</button>
      `;

      initTooltips(container);

      expect(window.bootstrap.Tooltip).toHaveBeenCalledTimes(1);
      expect(window.bootstrap.Tooltip).toHaveBeenCalledWith(container.querySelector('[data-bs-toggle="tooltip"]'));
    });

    it('initialises native Popover on [data-bs-toggle="popover"] with placement left and html true', () => {
      container.innerHTML = `
        <button id="player_42" data-bs-toggle="popover" data-bs-placement="left">Click</button>
      `;

      initPopovers(container);

      expect(window.bootstrap.Popover).toHaveBeenCalledTimes(1);
      const button = container.querySelector('[data-bs-toggle="popover"]');
      expect(window.bootstrap.Popover).toHaveBeenCalledWith(
        button,
        expect.objectContaining({ placement: 'left', html: true, content: expect.any(Function) })
      );
    });

    it('does nothing when window.bootstrap is not available', () => {
      delete window.bootstrap;
      container.innerHTML = `
        <button data-bs-toggle="tooltip">Tooltip</button>
        <button data-bs-toggle="popover">Popover</button>
      `;

      expect(() => initTooltips(container)).not.toThrow();
      expect(() => initPopovers(container)).not.toThrow();
    });

    it('disposes existing Tooltip and Popover instances on reinit', () => {
      const existingTooltip = { dispose: jest.fn() };
      const existingPopover = { dispose: jest.fn() };

      window.bootstrap.Tooltip.getInstance.mockReturnValue(existingTooltip);
      window.bootstrap.Popover.getInstance.mockReturnValue(existingPopover);

      container.innerHTML = `
        <button data-bs-toggle="tooltip">Tooltip</button>
        <button data-bs-toggle="popover">Popover</button>
      `;

      initTooltips(container);
      expect(existingTooltip.dispose).toHaveBeenCalledTimes(1);

      initPopovers(container);
      expect(existingPopover.dispose).toHaveBeenCalledTimes(1);
    });

    it('populates popover body asynchronously via showPlayerClubs when show.bs.popover is triggered', async () => {
      container.innerHTML = `
        <button id="player_77" data-bs-toggle="popover">Show clubs</button>
      `;

      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: [{ name: 'Leigh CC' }] }),
      });

      initPopovers(container);

      const button = container.querySelector('#player_77');
      button.dispatchEvent(new Event('show.bs.popover'));

      // Wait for async fetch to resolve and popover content to update
      await new Promise(process.nextTick);

      expect(mockFetch).toHaveBeenCalledTimes(1);
      expect(mockPopoverInstance.setContent).toHaveBeenCalledWith({
        '.popover-body': 'Leigh CC<br />',
      });
    });

    it('updates popover with error message on async fetch failure', async () => {
      container.innerHTML = `
        <button id="player_88" data-bs-toggle="popover">Show clubs</button>
      `;

      mockFetch.mockRejectedValueOnce(new Error('Network disconnected'));

      initPopovers(container);

      const button = container.querySelector('#player_88');
      button.dispatchEvent(new Event('show.bs.popover'));

      await new Promise(process.nextTick);

      expect(mockPopoverInstance.setContent).toHaveBeenCalledWith({
        '.popover-body': 'Network disconnected',
      });
    });

    it('guards against re-entrant show.bs.popover events when setContent re-fires show (as in Bootstrap 5.3)', async () => {
      container.innerHTML = `
        <button id="player_77" data-bs-toggle="popover">Show clubs</button>
      `;

      const button = container.querySelector('#player_77');

      // Emulate real Bootstrap 5.3 setContent() behavior:
      // if shown, Bootstrap disposes popper and calls show(), which re-triggers show.bs.popover
      mockPopoverInstance.setContent = jest.fn(() => {
        button.dispatchEvent(new Event('show.bs.popover'));
      });

      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: [{ name: 'Leigh CC' }] }),
      });

      initPopovers(container);

      button.dispatchEvent(new Event('show.bs.popover'));

      await new Promise(process.nextTick);

      // fetch should only be called once, not looping indefinitely
      expect(mockFetch).toHaveBeenCalledTimes(1);
      expect(mockPopoverInstance.setContent).toHaveBeenCalledTimes(1);
    });

    it('resets loaded guard when hidden.bs.popover is fired so subsequent show cycles can re-fetch', async () => {
      container.innerHTML = `
        <button id="player_77" data-bs-toggle="popover">Show clubs</button>
      `;

      const button = container.querySelector('#player_77');

      mockFetch
        .mockResolvedValueOnce({
          ok: true,
          json: async () => ({ data: [{ name: 'Leigh CC' }] }),
        })
        .mockResolvedValueOnce({
          ok: true,
          json: async () => ({ data: [{ name: 'Westcliff CC' }] }),
        });

      initPopovers(container);

      // First open cycle
      button.dispatchEvent(new Event('show.bs.popover'));
      await new Promise(process.nextTick);
      expect(mockFetch).toHaveBeenCalledTimes(1);
      expect(mockPopoverInstance.setContent).toHaveBeenLastCalledWith({
        '.popover-body': 'Leigh CC<br />',
      });

      // Popover is closed (hidden event fired by Bootstrap)
      button.dispatchEvent(new Event('hidden.bs.popover'));

      // Second open cycle
      button.dispatchEvent(new Event('show.bs.popover'));
      await new Promise(process.nextTick);
      expect(mockFetch).toHaveBeenCalledTimes(2);
      expect(mockPopoverInstance.setContent).toHaveBeenLastCalledWith({
        '.popover-body': 'Westcliff CC<br />',
      });
    });

    it('updates popover via popover.tip when setContent is not available', async () => {
      delete mockPopoverInstance.setContent;
      const body = document.createElement('div');
      body.className = 'popover-body';
      mockPopoverInstance.tip.appendChild(body);

      container.innerHTML = `
        <button id="player_99" data-bs-toggle="popover">Show clubs</button>
      `;

      mockFetch.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: [{ name: 'Westcliff Hard' }] }),
      });

      initPopovers(container);

      const button = container.querySelector('#player_99');
      button.dispatchEvent(new Event('show.bs.popover'));

      await new Promise(process.nextTick);

      expect(body.innerHTML).toMatch(/^Westcliff Hard<br\s*\/?>$/);
    });

    it('disposePopovers and disposeTooltips cleanly handle calls on elements without instances', () => {
      container.innerHTML = `
        <button data-bs-toggle="tooltip">Tooltip</button>
        <button data-bs-toggle="popover">Popover</button>
      `;

      expect(() => disposeTooltips(container)).not.toThrow();
      expect(() => disposePopovers(container)).not.toThrow();
    });
  });

  describe('initAdminUI', () => {
    it('initialises all admin UI enhancements together without errors', () => {
      window.bootstrap = {
        Tooltip: jest.fn(),
        Popover: jest.fn(),
      };

      container.innerHTML = `
        <a class="top-link" href="#">Link</a>
        <input class="rank-input" value="1">
        <div id="teams-filter"><input class="js-active" value="0"></div>
        <table class="standings-table sortable">
          <tr><td>Team</td></tr>
        </table>
        <button data-bs-toggle="tooltip">Tip</button>
        <button data-bs-toggle="popover">Pop</button>
      `;

      expect(() => initAdminUI(container)).not.toThrow();

      expect(window.bootstrap.Tooltip).toHaveBeenCalled();
      expect(window.bootstrap.Popover).toHaveBeenCalled();
      expect(container.querySelector('.top-link').style.display).toBe('none');
      expect(container.querySelector('input.rank-input').disabled).toBe(true);
      expect(container.querySelector('#teams-filter > input.js-active').value).toBe('1');
      expect(container.querySelector('.standings-table.sortable tr').getAttribute('draggable')).toBe('true');
    });
  });
});
