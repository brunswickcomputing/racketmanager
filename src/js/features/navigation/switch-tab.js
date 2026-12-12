/**
 * Switch Tab (List/Grid) - Modularized from legacy Racketmanager.switchTab
 * Uses delegated handler and data-action="switch-tab" with data-tabid="tab-list|tab-grid".
 */

/**
 * Perform the tab switch logic
 * @param {HTMLElement} elem - The clicked button element
 */
export function switchTab(elem) {
  if (!elem) {return;}
  const selectedTab = (elem.dataset?.tabid || '').toLowerCase();
  const matches = document.querySelectorAll('.match');
  const matchGroups = document.querySelectorAll('.match-group');
  const tabList = document.querySelector('#tab-list');
  const tabGrid = document.querySelector('#tab-grid');

  switch (selectedTab) {
    case 'tab-grid':
      matchGroups.forEach(mg => mg.classList.add('match-group--grid'));
      matches.forEach(m => m.classList.remove('match--list'));
      tabList?.classList.remove('active');
      tabGrid?.classList.add('active');
      break;
    case 'tab-list':
      matchGroups.forEach(mg => mg.classList.remove('match-group--grid'));
      tabGrid?.classList.remove('active');
      matches.forEach(m => m.classList.add('match--list'));
      tabList?.classList.add('active');
      break;
    default:
      // no-op
      break;
  }
}

/**
 * Delegated handler for switch-tab clicks
 */
function handleSwitchTabClick(e) {
  const btn = e.target?.closest?.('[data-action="switch-tab"]');
  if (btn) {
    if (typeof e.preventDefault === 'function') {e.preventDefault();}
    switchTab(btn);
  }
}

/**
 * Initialise delegated handler for switch-tab
 */
export function initializeSwitchTab() {
  document.removeEventListener('click', handleSwitchTabClick);
  document.addEventListener('click', handleSwitchTabClick);
}
