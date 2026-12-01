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
}

/**
 * Activate a tab or pill by its id (without the leading #)
 * @param {string} tabId
 */
export function activateTab(tabId) {
  if (!tabId) return;
  const btn = document.querySelector(`.nav-tabs button[data-bs-target="#${tabId}"], .nav-pills button[data-bs-target="#${tabId}"]`);
  if (btn && globalThis.bootstrap?.Tab) {
    try {
      const tab = globalThis.bootstrap.Tab.getOrCreateInstance ? globalThis.bootstrap.Tab.getOrCreateInstance(btn) : new globalThis.bootstrap.Tab(btn);
      tab.show();
      return;
    } catch (e) {
      console.error(e);
    }
  }

  // Fallback: toggle classes manually if Bootstrap tab plugin not present
  try {
    const pane = document.querySelector('#' + tabId);
    if (btn) {
      // Deactivate active buttons
      document.querySelectorAll('.nav-tabs .nav-link.active, .nav-pills .nav-link.active')
        .forEach(el => el.classList.remove('active'));
      btn.classList.add('active');
    }
    if (pane) {
      // Hide all panes
      document.querySelectorAll('.tab-content .tab-pane')
        .forEach(el => { el.classList.remove('active', 'show'); el.classList.add('fade'); });
      // Show target pane
      pane.classList.remove('fade');
      pane.classList.add('active', 'show');
    }
  } catch (e) { console.error(e); }
}

/**
 * Initialise: scan for elements with data-action="activate-tab" and activate the given tab
 */
export function initializeActivateTab() {
  try {
    document.querySelectorAll('[data-action="activate-tab"]').forEach((elem) => {
      const tabId = elem.dataset?.tabid || elem.dataset.tabid;
      if (tabId) {
        activateTab(tabId);
      }
    });
  } catch (e) { console.error(e); }
}
