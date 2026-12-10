/**
 * Activate Tab (Login/Register) - Modularized from legacy activaTab
 * - Provides a simple helper to show a Bootstrap tab/pill by id
 * - Initialises automatically on elements that declare data-action="activate-tab"
 */

/**
 * Switch matching tab buttons across nav styles (navbar, tabs, pills) by tab target id.
 *
 * @param {string} tab
 */
export function activaTab(tab) {
  if (!tab || typeof document === 'undefined') {
    return;
  }
  const selector = `.navbar-nav button[data-bs-target="#${tab}"], .nav-tabs button[data-bs-target="#${tab}"], .nav-pills button[data-bs-target="#${tab}"]`;
  const buttons = document.querySelectorAll(selector);
  const bs = typeof window !== 'undefined' ? window.bootstrap : null;

  buttons.forEach((btn) => {
    if (bs?.Tab) {
      if (typeof bs.Tab.getOrCreateInstance === 'function') {
        bs.Tab.getOrCreateInstance(btn).show();
      } else if (typeof bs.Tab === 'function') {
        new bs.Tab(btn).show();
      }
    } else if (typeof btn.click === 'function') {
      btn.click();
    }
  });

  if (!bs?.Tab) {
    try {
      const pane = document.querySelector('#' + tab);
      if (buttons.length > 0) {
        document.querySelectorAll('.nav-tabs .nav-link.active, .nav-pills .nav-link.active, .navbar-nav .nav-link.active')
          .forEach((el) => el.classList.remove('active'));
        buttons.forEach((btn) => btn.classList.add('active'));
      }
      if (pane) {
        document.querySelectorAll('.tab-content .tab-pane')
          .forEach((el) => {
            el.classList.remove('active', 'show');
            el.classList.add('fade');
          });
        pane.classList.remove('fade');
        pane.classList.add('active', 'show');
      }
    } catch (e) {
      console.error(e);
    }
  }
}

/**
 * Activate a tab or pill by its id (without the leading #)
 * @param {string} tabId
 */
export function activateTab(tabId) {
  activaTab(tabId);
}

/**
 * Initialise: scan for elements with data-action="activate-tab" and activate the given tab.
 * Avoids re-activating already handled markers and scopes search to root.
 *
 * @param {Document|HTMLElement|Element} [root=document]
 */
export function initializeActivateTab(root = document) {
  const context = (root && typeof root.querySelectorAll === 'function') ? root : document;
  if (!context || typeof context.querySelectorAll !== 'function') {
    return;
  }
  try {
    const markers = [];
    if (typeof context.matches === 'function' && context.matches('[data-action="activate-tab"]:not([data-tab-activated])')) {
      markers.push(context);
    }
    markers.push(...context.querySelectorAll('[data-action="activate-tab"]:not([data-tab-activated])'));
    markers.forEach((elem) => {
      elem.setAttribute('data-tab-activated', 'true');
      const tabId = elem.dataset?.tabid || elem.getAttribute('data-tabid');
      if (tabId) {
        activaTab(tabId);
      }
    });
  } catch (e) {
    console.error(e);
  }
}
