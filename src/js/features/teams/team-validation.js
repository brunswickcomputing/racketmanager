/**
 * Form validation for admin team forms (#teamPlayerFrm).
 *
 * @module features/teams/team-validation
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';

/**
 * Check if a team name already exists via asynchronous fetch.
 *
 * @param {string} teamVal
 * @returns {Promise<string>}
 */
export async function requestTeamDuplicateCheck(teamVal) {
    if (typeof window === 'undefined' || typeof fetch !== 'function') {
        return '';
    }

    const url = getAjaxUrl();
    const params = new URLSearchParams();
    params.append('name', teamVal);
    params.append('action', 'racketmanager_check_team_exists');
    params.append('security', getAjaxNonce());

    try {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body: params.toString(),
        });

        if (!res.ok) {
            return 'Error with team name check\n';
        }

        const response = await res.json();
        if (response?.data) {
            return 'Team already exists\n';
        }
        return '';
    } catch {
        return 'Error with team name check\n';
    }
}

/**
 * Check if team name is set or duplicate via AJAX.
 *
 * @param {string} teamVal
 * @param {string} teamIdVal
 * @returns {Promise<string>} Error message or empty string
 */
export async function checkTeamNameExists(teamVal, teamIdVal) {
    if (teamVal === '') {
        return 'Team name not set\n';
    }
    if (teamIdVal === '') {
        return await requestTeamDuplicateCheck(teamVal);
    }
    return '';
}

/**
 * Validate required and optional team players.
 *
 * @param {string|null|undefined} p1Val
 * @param {string|null|undefined} p2Val
 * @returns {string} Error message or empty string
 */
export function checkRequiredPlayers(p1Val, p2Val) {
    let msg = '';
    if (!p1Val) {
        msg += 'Player 1 not set\n';
    }
    if (p2Val === '') {
        msg += 'Player 2 not set\n';
    }
    return msg;
}

/**
 * Validate that a club is selected.
 *
 * @param {string|null|undefined} clubIdVal
 * @returns {string} Error message or empty string
 */
export function checkClubSelected(clubIdVal) {
    if (clubIdVal === '0' || clubIdVal === null || clubIdVal === '' || clubIdVal === undefined) {
        return 'Club not set\n';
    }
    return '';
}

/**
 * Display validation error message and prevent default event.
 *
 * @param {string} msg
 * @param {Event} [event]
 */
export function displayValidationErrorMessage(msg, event) {
    const errorMsgEl = document.getElementById('errorMsg');
    if (errorMsgEl) {
        errorMsgEl.style.display = '';
        errorMsgEl.textContent = msg;
    }
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }
}

/**
 * Validate the team player form before submission.
 *
 * @param {Event} [event]
 * @returns {Promise<boolean>}
 */
export async function validateTeamPlayerForm(event) {
    const teamEl = document.getElementById('team');
    const teamIdEl = document.getElementById('team_id');
    const teamVal = teamEl ? teamEl.value : '';
    const teamIdVal = teamIdEl ? teamIdEl.value : '';

    let msg = await checkTeamNameExists(teamVal, teamIdVal);

    const teamPlayer1El = document.getElementById('teamPlayer1');
    const teamPlayerId2El = document.getElementById('teamPlayerId2');
    const p1Val = teamPlayer1El ? teamPlayer1El.value : '';
    const p2Val = teamPlayerId2El ? teamPlayerId2El.value : null;
    msg += checkRequiredPlayers(p1Val, p2Val);

    const clubIdEl = document.getElementById('clubId');
    const clubIdVal = clubIdEl ? clubIdEl.value : null;
    msg += checkClubSelected(clubIdVal);

    if (msg !== '') {
        displayValidationErrorMessage(msg, event);
        return false;
    }
    return true;
}

/**
 * Bind pageshow listener to reset submission lock when page is restored from bfcache.
 *
 * @param {HTMLFormElement|HTMLElement|EventTarget} form
 */
function bindBfcachePageShow(form) {
    if (typeof window !== 'undefined' && typeof window.addEventListener === 'function' && !form._rmPageShowBound) {
        form._rmPageShowBound = true;
        window.addEventListener('pageshow', (event) => {
            if (event?.persisted) {
                form._isSubmitting = false;
            }
        });
    }
}

/**
 * Form submit handler with double-submit protection, async validation,
 * and submitter button preservation.
 *
 * @param {Event} event
 * @returns {Promise<boolean>}
 */
/**
 * Resolves the target form element from the event or document.
 *
 * @param {Event} event
 * @returns {HTMLFormElement|null}
 */
function resolveForm(event) {
    if (event?.currentTarget) {
        return event.currentTarget;
    }
    if (event?.target?.tagName === 'FORM') {
        return event.target;
    }
    return typeof document !== 'undefined' ? document.getElementById('teamPlayerFrm') : null;
}

/**
 * Validates native HTML5 form constraints and triggers validation UI if invalid.
 *
 * @param {HTMLFormElement} form
 * @returns {boolean}
 */
function checkFormValidity(form) {
    if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
        if (typeof form.reportValidity === 'function') {
            form.reportValidity();
        }
        return false;
    }
    return true;
}

/**
 * Appends or updates a hidden input to preserve the submit button's name and value in legacy submits.
 *
 * @param {HTMLFormElement} form
 * @param {HTMLElement|null} submitter
 */
function appendSubmitterField(form, submitter) {
    if (!submitter?.name) {
        return;
    }
    let hidden = form.querySelector(`input[type="hidden"][name="${submitter.name}"][data-rm-submitter]`);
    if (!hidden) {
        hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = submitter.name;
        hidden.dataset.rmSubmitter = 'true';
        form.appendChild(hidden);
    }
    hidden.value = submitter.value ?? '';
}

/**
 * Dispatches form submission with fallback for browsers without requestSubmit support.
 *
 * @param {HTMLFormElement} form
 * @param {HTMLElement|null} submitter
 * @returns {boolean}
 */
function dispatchFormSubmit(form, submitter) {
    form._bypassAsyncValidation = true;
    try {
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit(submitter || undefined);
        } else {
            appendSubmitterField(form, submitter);
            if (typeof form.submit === 'function') {
                form.submit();
            } else if (typeof HTMLFormElement.prototype.submit === 'function') {
                HTMLFormElement.prototype.submit.call(form);
            }
        }
        return true;
    } catch {
        form._isSubmitting = false;
        return false;
    } finally {
        form._bypassAsyncValidation = false;
    }
}

/**
 * Form submit handler with double-submit protection, async validation,
 * and submitter button preservation.
 *
 * @param {Event} event
 * @returns {Promise<boolean>}
 */
export async function handleTeamFormSubmit(event) {
    const form = resolveForm(event);
    if (!form) {
        return false;
    }

    if (form._bypassAsyncValidation) {
        return true;
    }

    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }

    if (form._isSubmitting) {
        return false;
    }
    form._isSubmitting = true;

    bindBfcachePageShow(form);

    let submitted = false;
    try {
        const isValid = await validateTeamPlayerForm(event);
        if (!isValid || !checkFormValidity(form)) {
            return false;
        }

        submitted = dispatchFormSubmit(form, event?.submitter);
        return submitted;
    } finally {
        if (!submitted) {
            form._isSubmitting = false;
        }
    }
}
/**
 * Attach validation submit listener to #teamPlayerFrm.
 *
 * @param {Document|HTMLElement} [root=document]
 */
export function initTeamValidation(root = document) {
    if (!root || typeof root.querySelector !== 'function') {
        return;
    }
    const form = root.querySelector('#teamPlayerFrm');
    if (form) {
        form.addEventListener('submit', handleTeamFormSubmit);
        bindBfcachePageShow(form);
    }
}

export { initTeamValidation as initializeTeamValidation };
