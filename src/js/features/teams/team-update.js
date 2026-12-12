/**
 * Teams - Team Update (Phase 10 clean-up)
 * Modularized replacement for legacy Racketmanager.updateTeam
 */

import { getAjaxUrl } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';

const ACTION_UPDATE_TEAM = 'racketmanager_update_team';

const CAPTAIN_SUMMARY_FIELDS = [
    { inputPrefix: 'captain', targetPrefix: 'captain-name' },
    { inputPrefix: 'contactno', targetPrefix: 'captain-contact-no' },
    { inputPrefix: 'contactemail', targetPrefix: 'captain-contact-email' },
];

/**
 * Discover event and team ids from form inputs, supporting legacy index fallbacks.
 * @param {HTMLFormElement} form
 * @returns {{ event: string, team: string }}
 */
function getEventAndTeamIds(form) {
    const event = form.querySelector('#event_id')?.value || form[3]?.value;
    const team = form.querySelector('#team_id')?.value || form[2]?.value;
    return { event, team };
}

/**
 * Build UI selectors scoped to the current event and team.
 * @param {string} event
 * @param {string} team
 * @returns {{ submitButton: string, alertField: string, alertTextField: string }}
 */
function getTeamUpdateSelectors(event, team) {
    const suffix = `-${event}-${team}`;
    return {
        submitButton: `#teamUpdateSubmit${suffix}`,
        alertField: `#teamUpdateResponse${suffix}`,
        alertTextField: `#teamUpdateResponseText${suffix}`,
    };
}

/**
 * Serialize form data and ensure required team/event parameters and action are set.
 * @param {HTMLFormElement} form
 * @param {string} event
 * @param {string} team
 * @returns {URLSearchParams}
 */
function buildTeamUpdateParams(form, event, team) {
    const params = new URLSearchParams(new FormData(form));
    if (event && !params.has('event_id')) {
        params.append('event_id', event);
    }
    if (team && !params.has('team_id')) {
        params.append('team_id', team);
    }
    params.set('action', ACTION_UPDATE_TEAM);
    return params;
}

/**
 * Reset UI alert messages and clear previous validation error states.
 * @param {HTMLElement|null} submitBtnEl
 * @param {HTMLElement|null} alertEl
 * @param {HTMLElement|null} alertTextEl
 */
function resetValidationAndAlerts(submitBtnEl, alertEl, alertTextEl) {
    if (submitBtnEl) {submitBtnEl.style.display = 'none';}
    if (alertEl) {
        alertEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
        alertEl.style.display = 'none';
    }
    if (alertTextEl) {
        alertTextEl.innerHTML = '';
    }
    document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    document.querySelectorAll('.invalid-feedback').forEach(el => {
        if ('value' in el) {el.value = '';}
    });
}

/**
 * Execute HTTP POST to update team via WordPress AJAX endpoint.
 * @param {URLSearchParams} params
 * @returns {Promise<{ res: Response, data: any }>}
 */
async function sendTeamUpdateRequest(params) {
    const res = await fetch(getAjaxUrl(), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: params.toString(),
    });
    const data = await res.json().catch(() => null);
    return { res, data };
}

/**
 * Update captain and contact summary fields on the page.
 * @param {string} event
 * @param {string} team
 */
function updateCaptainSummary(event, team) {
    CAPTAIN_SUMMARY_FIELDS.forEach(({ inputPrefix, targetPrefix }) => {
        const inputEl = document.querySelector(`#${inputPrefix}-${event}-${team}`);
        if (inputEl?.value) {
            const targetEl = document.querySelector(`#${targetPrefix}-${event}-${team}`);
            if (targetEl) {
                targetEl.textContent = inputEl.value;
            }
        }
    });
}

/**
 * Update a team using the form values inside the clicked button's form
 * @param {HTMLElement} link - the clicked button inside the form
 */
export async function updateTeam(link) {
    const form = link?.form;
    if (!form?.id) {return;}

    const { event, team } = getEventAndTeamIds(form);
    const { submitButton, alertField, alertTextField } = getTeamUpdateSelectors(event, team);

    const submitBtnEl = document.querySelector(submitButton);
    const alertEl = document.querySelector(alertField);
    const alertTextEl = document.querySelector(alertTextField);

    resetValidationAndAlerts(submitBtnEl, alertEl, alertTextEl);
    const params = buildTeamUpdateParams(form, event, team);

    try {
        const { res, data } = await sendTeamUpdateRequest(params);

        if (!res.ok || (data?.success === false)) {
            handleAjaxError(data || { status: res.status, statusText: res.statusText }, alertTextField, alertField);
        } else {
            updateCaptainSummary(event, team);
            if (alertEl) {alertEl.classList.add('alert--success');}
            if (alertTextEl) {alertTextEl.innerHTML = data?.data ?? '';}
        }
    } catch (err) {
        handleAjaxError(err, alertTextField, alertField);
    } finally {
        if (alertEl) {alertEl.style.display = '';}
        if (submitBtnEl) {submitBtnEl.style.display = '';}
    }
}

let teamUpdateInitialized = false;

function handleTeamUpdateClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') {return;}
    const link = e.target.closest('[data-action="update-team"]');
    if (!link) {return;}
    if (typeof e.preventDefault === 'function') {e.preventDefault();}
    void updateTeam(link);
}

/**
 * Initialise delegated handler for updating team
 */
export function initializeTeamUpdate() {
    if (!teamUpdateInitialized) {
        document.addEventListener('click', handleTeamUpdateClick);
        teamUpdateInitialized = true;
    }
}