/**
 * Delegated event actions for RacketManager admin templates.
 *
 * @module features/admin/admin-actions
 */

import { getDataAttr } from '../../utils/dom-utils.js';

/**
 * Locate the master checkbox within a form (thead or fallback IDs).
 *
 * @param {HTMLFormElement} form
 * @returns {HTMLInputElement|null}
 */
export function findMasterCheckbox(form) {
  if (!form || !(form instanceof HTMLFormElement)) {
    return null;
  }
  const theadMaster = form.querySelector('thead input[type="checkbox"]');
  if (theadMaster) {
    return theadMaster;
  }
  return form.querySelector('#checkAll, #checkAllSeasons, #event-select-all, #check-all-teams, #check-all-matches, #check-all-competitions, #checkALL, #checkAllInvoices, #event-all');
}

/**
 * Determine the desired checked state for row checkboxes.
 *
 * @param {HTMLFormElement} form
 * @param {HTMLInputElement|null} master
 * @returns {boolean}
 */
export function resolveDesiredCheckState(form, master) {
  if (master) {
    return Boolean(master.checked);
  }
  const rows = form.querySelectorAll('tbody input[type="checkbox"]:not(:disabled)');
  return Array.prototype.some.call(rows, (cb) => !cb.checked);
}

/**
 * Apply the desired checked state to non-disabled row checkboxes.
 *
 * @param {HTMLFormElement} form
 * @param {HTMLInputElement|null} master
 * @param {boolean} desiredState
 */
export function applyCheckStateToInputs(form, master, desiredState) {
  const inputs = form.querySelectorAll('input[type="checkbox"]');
  Array.prototype.forEach.call(inputs, (cb) => {
    if (cb === master || cb.disabled) {
      return;
    }
    cb.checked = desiredState;
  });
}

/**
 * Toggle all row checkboxes within the given form to match master or inferred state.
 *
 * @param {HTMLFormElement} form
 */
export function checkAll(form) {
  if (!form || !(form instanceof HTMLFormElement)) {
    return;
  }
  const master = findMasterCheckbox(form);
  const desiredState = resolveDesiredCheckState(form, master);
  applyCheckStateToInputs(form, master, desiredState);
}

/**
 * Sync club name into shortcode if shortcode input is currently empty.
 */
export function setShortcode() {
  if (typeof document === 'undefined') {
    return;
  }
  const clubInput = document.getElementById('club');
  const shortcodeInput = document.getElementById('shortcode');
  if (clubInput && shortcodeInput && !shortcodeInput.value) {
    shortcodeInput.value = clubInput.value;
  }
}

/**
 * Invoke a method on window.Racketmanager if available.
 *
 * @param {string} method
 * @param {...*} args
 */
export function invokeRacketmanagerMethod(method, ...args) {
  if (typeof window !== 'undefined' && window.Racketmanager && typeof window.Racketmanager[method] === 'function') {
    window.Racketmanager[method](...args);
  }
}

export function handleCheckAllAction(el) {
    let form = null;
    const targetId = el.dataset?.target || null;
    if (targetId) {
    form = document.getElementById(targetId);
  }
  if (!form) {
    form = (typeof el.closest === 'function' ? el.closest('form') : null) || el.form;
  }
  if (form) {
    invokeRacketmanagerMethod('checkAll', form);
  }
}

export function handleNotifyTeamsAction(el) {
    const matchId = el.dataset?.matchId ?? null;
    invokeRacketmanagerMethod('notifyTeams', matchId);
}

export function handleSetNumMatchDaysClickAction(el) {
  // Only handle click for radio buttons, matching the original onclick attribute in season-edit.php
  if (el.type === 'radio') {
    invokeRacketmanagerMethod('setNumMatchDays');
  }
}

export function handleEmailConstitutionAction(el, e) {
  const eventId = getDataAttr(el, 'eventId');
  invokeRacketmanagerMethod('emailConstitution', e, eventId);
}

export function handleNotifyOpenAction(el, e) {
  const competitionId = getDataAttr(el, 'competitionId');
  const season = getDataAttr(el, 'season');
  invokeRacketmanagerMethod('notify_open', e, competitionId, season);
}

export function handleNotifyTournamentEntryOpenAction(el, e) {
  const tournamentId = getDataAttr(el, 'tournamentId');
  invokeRacketmanagerMethod('notifyTournamentEntryOpen', e, tournamentId);
}

export function handleSendFixturesAction(el, e) {
  const eventId = getDataAttr(el, 'eventId');
  invokeRacketmanagerMethod('sendFixtures', e, eventId);
}

const CLICK_ACTION_MAP = Object.freeze(Object.assign(Object.create(null), {
  'check-all': handleCheckAllAction,
  'notify-teams': handleNotifyTeamsAction,
  'set-num-match-days': handleSetNumMatchDaysClickAction,
  'email-constitution': handleEmailConstitutionAction,
  'notify-open': handleNotifyOpenAction,
  'notify-tournament-entry-open': handleNotifyTournamentEntryOpenAction,
  'send-fixtures': handleSendFixturesAction,
}));

/**
 * Handle delegated click events.
 *
 * @param {Event} e
 */
function handleClick(e) {
    const target = e.target;
    const el = target && typeof target.closest === 'function' ? target.closest('[data-action]') : null;
    if (!el) {
    return;
  }

    const action = getDataAttr(el, 'action');
    if (!action) {
    return;
  }

    const handler = CLICK_ACTION_MAP[action];
    if (handler) {
    handler(el, e);
  }
}

export function handleSetMatchDateAction(el) {
    const idx = Number(el.dataset?.index ?? 0);
    const maxFixtures = Number(el.dataset?.maxFixtures ?? 0);
    const mode = el.dataset?.mode || '';
    invokeRacketmanagerMethod('setMatchDate', el.value, idx, maxFixtures, mode);
}

export function handleSetMatchDayPopUpAction(el) {
    let popIdx = Number(el.dataset?.index ?? 0);
    let popMaxFixtures = Number(el.dataset?.maxFixtures ?? 0);
    let popMode = el.dataset?.mode || '';
  invokeRacketmanagerMethod('setMatchDayPopUp', el.value, popIdx, popMaxFixtures, popMode);
}

export function handleInsertHomeStadiumAction(el) {
    let stadiumIdx = Number(el.dataset?.index ?? 0);
    let homeTeamInput = document.getElementById('home_team_' + stadiumIdx);
    let teamId = homeTeamInput ? homeTeamInput.value : el.value;
  invokeRacketmanagerMethod('insertHomeStadium', teamId, stadiumIdx);
}

export function handleSetNumMatchDaysChangeAction(el) {
  // Only handle change for non-radio inputs (e.g. #max_teams number input),
  // preventing duplicate calls when a radio button is clicked (firing both click and change).
  if (el.type !== 'radio') {
    invokeRacketmanagerMethod('setNumMatchDays');
  }
}

export function handleInput(e) {
  let target = e.target;
  let el = target && typeof target.closest === 'function' ? target.closest('[data-action]') : null;
  if (!el || el.type === 'radio' || el.type === 'checkbox') {
    return;
  }

  let action = getDataAttr(el, 'action');
  if (action === 'set-num-match-days') {
    invokeRacketmanagerMethod('setNumMatchDays');
  } else if (action === 'set-end-date') {
    invokeRacketmanagerMethod('setEndDate');
  }
}

const CHANGE_ZERO_ARG_ACTIONS = Object.freeze(Object.assign(Object.create(null), {
  'set-end-date': 'setEndDate',
  'set-event-name': 'setEventName',
  'set-shortcode': 'setShortcode',
  'set-tournament-open-date': 'setTournamentOpenDate',
}));

const CHANGE_ACTION_HANDLERS = Object.freeze(Object.assign(Object.create(null), {
  'set-num-match-days': handleSetNumMatchDaysChangeAction,
  'get-import-option': function (el) {
    invokeRacketmanagerMethod('getImportOption', el.value);
  },
  'set-match-date': handleSetMatchDateAction,
  'set-match-day-pop-up': handleSetMatchDayPopUpAction,
  'insert-home-stadium': handleInsertHomeStadiumAction,
}));

/**
 * Handle delegated change events.
 *
 * @param {Event} e
 */
function handleChange(e) {
    let target = e.target;
    let el = target && typeof target.closest === 'function' ? target.closest('[data-action]') : null;
  if (!el) {
    return;
  }

    let action = getDataAttr(el, 'action');
  if (!action) {
    return;
  }

    let zeroArgMethod = CHANGE_ZERO_ARG_ACTIONS[action];
  if (zeroArgMethod) {
    invokeRacketmanagerMethod(zeroArgMethod);
    return;
  }

    let handler = CHANGE_ACTION_HANDLERS[action];
  if (handler) {
    handler(el);
  }
}

/**
 * Handle delegated focusout events.
 *
 * @param {Event} e
 */
function handleFocusOut(e) {
    let target = e.target;
    let el = target && typeof target.closest === 'function' ? target.closest('[data-action]') : null;
  if (!el) {
    return;
  }

    let action = getDataAttr(el, 'action');
  if (action === 'save-add-points') {
      let tableId = el.dataset?.tableId ?? null;
    if (window.Racketmanager && typeof window.Racketmanager.saveAddPoints === 'function') {
      window.Racketmanager.saveAddPoints(el.value, tableId);
    }
  }
}

function getDocHeight(doc) {
  doc = doc || document;
    let body = doc.body;
    let html = doc.documentElement;
  return Math.max(
    body ? body.scrollHeight : 0,
    body ? body.offsetHeight : 0,
    html ? html.clientHeight : 0,
    html ? html.scrollHeight : 0,
    html ? html.offsetHeight : 0
  );
}

/**
 * Adjust iframe height to fit its content.
 *
 * @param {string|HTMLIFrameElement} id
 */
export function setIframeHeight(id) {
    const iframe = typeof id === 'string' ? document.getElementById(id) : id;
    if (!iframe) {return;}
  const doc = iframe.contentDocument || iframe.contentWindow?.document || null;
  if (!doc) {return;}
  iframe.style.visibility = 'hidden';
  iframe.style.height = '10px';
  iframe.style.height = getDocHeight(doc) + 4 + 'px';
  iframe.style.visibility = 'visible';
}

/**
 * Handle delegated load events (capturing phase).
 *
 * @param {Event} e
 */
function handleLoad(e) {
    let target = e.target;
    let el = (target && typeof target.closest === 'function') ? target.closest('[data-action="set-iframe-height"]') : null;
  if (!el && getDataAttr(target, 'action') === 'set-iframe-height') {
    el = target;
  }
  if (el) {
    setIframeHeight(el);
  }
}

/**
 * Register delegated event handlers for admin actions.
 *
 * @param {Document|HTMLElement} [root=document]
 */
export function registerAdminActions(root = document) {
  if (!root || typeof root.addEventListener !== 'function') {return;}
  if (root.__rmAdminActionsRegistered) {return;}
  root.__rmAdminActionsRegistered = true;

  root.addEventListener('click', handleClick);
  root.addEventListener('change', handleChange);
  root.addEventListener('input', handleInput);
  root.addEventListener('focusout', handleFocusOut);
  root.addEventListener('load', handleLoad, true);
}

export { registerAdminActions as initializeAdminActions };
