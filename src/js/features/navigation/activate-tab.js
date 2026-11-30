/**
 * Activate Tab (Login/Register) - Modularized from legacy activaTab
 * - Provides a simple helper to show a Bootstrap tab/pill by id
 * - Initializes automatically on elements that declare data-action="activate-tab"
 */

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
 * Initialize: scan for elements with data-action="activate-tab" and activate the given tab
 */
export function initializeActivateTab() {
  try {
    document.querySelectorAll('[data-action="activate-tab"]').forEach((elem) => {
      const tabId = elem.dataset?.tabid || elem.getAttribute('data-tabid');
      if (tabId) {
        activateTab(tabId);
      }
    });
  } catch (e) { console.error(e); }
}
