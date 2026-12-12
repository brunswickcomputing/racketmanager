/**
 * Teams - Team Ordering Feature (Phase 7)
 * Modularized implementation of legacy Racketmanager.showTeamOrderPlayers and Racketmanager.validateTeamOrder
 * using delegated event handlers and centralised utilities.
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { resetMatchScoresByFormId } from '../match/reset-match-scores.js';
import { destroyAutocompletesInContainer } from '../autocomplete';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const SELECT_CLUB = '#club_id';
const SELECT_EVENT = '#event_id';
const TEAM_ORDER_CONTAINER = '#team-order-details';
const TEAM_ORDER_RUBBERS = '#team-order-rubbers';
const ALERT_FIELD = '#teamOrderAlert';
const ALERT_TEXT = '#teamOrderAlertResponse';

/**
 * Fetches the team order players HTML from the server.
 *
 * @param {string} eventId
 * @param {string} clubId
 * @returns {Promise<string>}
 */
async function fetchTeamOrderPlayers(eventId, clubId) {
    const params = new URLSearchParams({
        eventId: String(eventId),
        clubId: String(clubId),
        action: 'racketmanager_show_team_order_players',
        security: getAjaxNonce(),
    });

    const res = await fetch(getAjaxUrl(), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: params.toString(),
    });

    if (!res.ok) {
        throw await res.json().catch(() => ({
            status: res.status,
            statusText: res.statusText,
        }));
    }

    return res.text();
}

/**
 * Updates the rubbers container with new HTML and re-initialises plugins.
 *
 * @param {HTMLElement|null} rubbersEl
 * @param {string} html
 */
function updateRubbersContainer(rubbersEl, html) {
    if (!rubbersEl) {return;}
    destroyAutocompletesInContainer(rubbersEl);
    rubbersEl.innerHTML = html;
    rubbersEl.style.display = '';
    dispatchContentLoaded(rubbersEl);
}

/**
 * Displays an AJAX error message in the alert field.
 *
 * @param {unknown} err
 * @param {HTMLElement|null} alertField
 */
function displayAlertError(err, alertField) {
    handleAjaxError(err, ALERT_TEXT, ALERT_FIELD);
    if (alertField) {
        alertField.style.display = '';
    }
}

/**
 * Load the team order players list after club/event selection
 *
 * @param {Event} [event]
 */
export async function showTeamOrderPlayers(event) {
    event?.preventDefault?.();

    const alertField = document.querySelector(ALERT_FIELD);
    if (alertField) {
        alertField.style.display = 'none';
    }

    const eventId = document.querySelector(SELECT_EVENT)?.value;
    const clubId = document.querySelector(SELECT_CLUB)?.value;
    if (!clubId || !eventId) {
        return; // need both to proceed
    }

    const rubbersEl = document.querySelector(TEAM_ORDER_RUBBERS);
    const containerEl = document.querySelector(TEAM_ORDER_CONTAINER);

    if (rubbersEl) {rubbersEl.style.display = 'none';}
    if (containerEl) {containerEl.classList.add('is-loading');}

    try {
        const html = await fetchTeamOrderPlayers(eventId, clubId);
        updateRubbersContainer(rubbersEl, html);
    } catch (err) {
        displayAlertError(err, alertField);
    } finally {
        if (rubbersEl) {rubbersEl.style.display = '';}
        if (containerEl) {containerEl.classList.remove('is-loading');}
    }
}

/**
 * Resets existing validation highlights, alert messages, and alert styling.
 *
 * @param {HTMLElement|null} alertField
 * @param {HTMLElement|null} alertText
 */
function resetValidationState(alertField, alertText) {
    document.querySelectorAll('.winner, .loser, .is-invalid').forEach((el) => {
        el.classList.remove('winner', 'loser', 'is-invalid');
    });
    if (alertField) {
        alertField.style.display = 'none';
        alertField.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
    if (alertText) {
        alertText.innerHTML = '';
    }
}

/**
 * Sends team order validation request to the server.
 *
 * @param {HTMLFormElement} form
 * @param {string} setTeam
 * @returns {Promise<Response>}
 */
async function postTeamOrderValidation(form, setTeam) {
    const formData = new FormData(form);
    formData.append('action', 'racketmanager_validate_team_order');
    formData.append('security', getAjaxNonce());
    formData.append('setTeam', setTeam || '');

    return fetch(getAjaxUrl(), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: new URLSearchParams(formData).toString(),
    });
}

/**
 * Updates DOM fields with validated rubber status and WTN values.
 *
 * @param {Record<string, { status?: string, status_class?: string, wtn?: string }>} [rubbers={}]
 */
function applyRubberUpdates(rubbers = {}) {
    Object.values(rubbers).forEach((rubber, index) => {
        const rubberNo = index + 1;
        const { status, status_class: statusClass, wtn } = rubber;

        const statusField = document.querySelector(`#match-status-${rubberNo}`);
        if (statusField) {
            if (statusClass) {statusField.classList.add(statusClass);}
            statusField.value = status ?? '';
        }

        const wtnField = document.querySelector(`#wtn_${rubberNo}`);
        if (wtnField) {
            if (statusClass) {wtnField.classList.add(statusClass);}
            wtnField.value = wtn ?? '';
        }
    });
}

/**
 * Renders the outcome alert message with appropriate success/danger styling.
 *
 * @param {HTMLElement|null} alertField
 * @param {HTMLElement|null} alertText
 * @param {boolean} valid
 * @param {string} [msg='']
 */
function renderValidationAlert(alertField, alertText, valid, msg = '') {
    if (alertText) {alertText.innerHTML = msg;}
    if (alertField) {
        alertField.classList.add(valid ? 'alert--success' : 'alert--danger');
        alertField.style.display = '';
    }
}

/**
 * Validate (and optionally set) team order
 *
 * @param {HTMLElement} link - clicked button inside team order form
 * @param {string} [setTeam=''] - optional flag indicating set operation
 */
export async function validateTeamOrder(link, setTeam = '') {
    if (!link?.form) {return;}

    const containerEl = document.querySelector(TEAM_ORDER_CONTAINER);
    const rubbersEl = document.querySelector(TEAM_ORDER_RUBBERS);
    const alertField = document.querySelector(ALERT_FIELD);
    const alertText = document.querySelector(ALERT_TEXT);

    if (containerEl) {containerEl.classList.add('is-loading');}
    if (rubbersEl) {rubbersEl.style.display = 'none';}

    resetValidationState(alertField, alertText);

    try {
        const res = await postTeamOrderValidation(link.form, setTeam);
        const response = await res.json().catch(() => null);

        if (!res.ok || !response) {
            displayAlertError(response || { status: res.status, statusText: res.statusText }, alertField);
            return;
        }

        const data = response?.data || {};
        applyRubberUpdates(data.rubbers);
        renderValidationAlert(alertField, alertText, !!data.valid, data.msg || '');
    } catch (err) {
        displayAlertError(err, alertField);
    } finally {
        if (rubbersEl) {rubbersEl.style.display = '';}
        if (containerEl) {containerEl.classList.remove('is-loading');}
    }
}

function handleTeamOrderChange(e) {
  if (!e?.target || typeof e.target.closest !== 'function') {return;}
  const select = e.target.closest(`${SELECT_CLUB}, ${SELECT_EVENT}`);
  if (select) {
    return showTeamOrderPlayers(e);
  }
}

function handleTeamOrderClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') {return;}

  const resetScoreBtn = e.target.closest('#resetMatchScore');
  if (resetScoreBtn) {
    e.preventDefault();
    return resetMatchScoresByFormId('match');
  }

  const setTeamBtn = e.target.closest('#setTeamButton');
  if (setTeamBtn) {
    e.preventDefault();
    const setTeam = setTeamBtn.dataset.setTeam || '';
    return validateTeamOrder(setTeamBtn, setTeam);
  }

  const validateTeamBtn = e.target.closest('#validateTeamButton');
  if (validateTeamBtn) {
    e.preventDefault();
    return validateTeamOrder(validateTeamBtn);
  }
}

/**
 * Initialise the Team Order feature with delegated handlers
 */
export function initializeTeamOrder() {
  document.removeEventListener('change', handleTeamOrderChange);
  document.addEventListener('change', handleTeamOrderChange);

  document.removeEventListener('click', handleTeamOrderClick);
  document.addEventListener('click', handleTeamOrderClick);
}
