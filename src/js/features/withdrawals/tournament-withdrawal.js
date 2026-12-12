/**
 * Tournament Withdrawal (Phase 6)
 * Modularise legacy Racketmanager.withdrawTournament and Racketmanager.confirmTournamentWithdraw
 * - Uses centralised AJAX utilities and error handling
 * - Provides delegated handlers (no globals/back-compat)
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { updateTotalPrice } from '../pricing/pricing.js';
import { checkToggle, showModal, hideModal} from '../modals';
import { destroyAutocompletesInContainer } from '../autocomplete';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const LIST_CONTAINER = '#liEventDetails';
const WITHDRAW_MODAL = '#partnerModal'; // Reuse existing modal container per legacy
const ENTRY_ALERT = '#entryAlert';
const ENTRY_ALERT_TEXT = '#entryAlertResponse';
const WITHDRAW_ALERT = '#withdrawResponse';
const WITHDRAW_ALERT_TEXT = '#withdrawResponseText';

/**
 * Open the tournament withdrawal confirmation modal
 * @param {Event} [event]
 */
export async function openWithdrawalModal(event) {
    if (event && typeof event.preventDefault === 'function') {event.preventDefault();}

    const listContainer = document.querySelector(LIST_CONTAINER);
    if (listContainer) {listContainer.classList.add('is-loading');}

    const eventsEntered = document.querySelector('#eventsEntered')?.value || '';
    const tournamentId = document.querySelector('#tournamentId')?.value || document.querySelector('#tournament_id')?.value || '';
    const playerId = document.querySelector('#playerId')?.value || '';

    const modalEl = document.querySelector(WITHDRAW_MODAL);
    const withdrawAlert = document.querySelector(WITHDRAW_ALERT);
    if (withdrawAlert) {withdrawAlert.style.display = 'none';}

    const params = new URLSearchParams({
        tournamentId: String(tournamentId),
        playerId: String(playerId),
        eventsEntered: String(eventsEntered),
        modal: 'partnerModal',
        action: 'racketmanager_tournament_withdrawal',
        security: getAjaxNonce(),
    });

    try {
        const res = await fetch(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: params.toString(),
        });

        const html = await res.text();
        if (listContainer) {listContainer.classList.remove('is-loading');}

        if (!res.ok) {
            handleAjaxError({ status: res.status, statusText: res.statusText }, ENTRY_ALERT_TEXT, ENTRY_ALERT);
            const entryAlert = document.querySelector(ENTRY_ALERT);
            if (entryAlert) {entryAlert.style.display = '';}
            return;
        }

        if (modalEl) {
            destroyAutocompletesInContainer(modalEl);
            modalEl.innerHTML = html;
            modalEl.style.display = '';
            showModal(modalEl);
            dispatchContentLoaded(modalEl);
        }
    } catch (err) {
        if (listContainer) {listContainer.classList.remove('is-loading');}
        handleAjaxError(err, ENTRY_ALERT_TEXT, ENTRY_ALERT);
        const entryAlert = document.querySelector(ENTRY_ALERT);
        if (entryAlert) {entryAlert.style.display = '';}
    }
}

/**
 * Reset alert container styling and empty its text content.
 *
 * @param {Element|null} alertEl
 * @param {Element|null} alertTextEl
 */
function resetAlert(alertEl, alertTextEl) {
    if (alertEl) {
        alertEl.style.display = 'none';
        alertEl.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
    if (alertTextEl) {
        alertTextEl.innerHTML = '';
    }
}

/**
 * Handle and display error in the withdrawal alert container.
 *
 * @param {*} error
 * @param {Element|null} alertEl
 */
function handleWithdrawalError(error, alertEl) {
    handleAjaxError(error, WITHDRAW_ALERT_TEXT, WITHDRAW_ALERT);
    if (alertEl) {
        alertEl.style.display = '';
    }
}

/**
 * Uncheck all entered tournament event checkboxes and trigger UI updates.
 */
function uncheckEnteredEvents() {
    const eventsEntered = document.querySelectorAll('input:checked.form-check--event');
    for (const element of eventsEntered) {
        element.checked = false;
        try {
            checkToggle(element, null);
        } catch (e) {
            console.error(e);
        }
    }
}

/**
 * Handle UI updates upon successful tournament withdrawal.
 *
 * @param {string} message
 * @param {Element|null} modalEl
 * @param {Element|null} entryAlert
 * @param {Element|null} entryAlertText
 */
function handleWithdrawalSuccess(message, modalEl, entryAlert, entryAlertText) {
    uncheckEnteredEvents();

    if (entryAlert) {
        entryAlert.classList.add('alert--success');
    }
    if (entryAlertText) {
        entryAlertText.innerHTML = message;
    }

    try {
        updateTotalPrice();
    } catch (e) {
        console.error(e);
    }

    if (modalEl) {
        hideModal(modalEl);
    }
    if (entryAlert) {
        entryAlert.style.display = '';
    }
}

/**
 * Send the tournament withdrawal request to the server.
 *
 * @param {string} tournamentId
 * @param {string} playerId
 * @returns {Promise<{ ok: boolean, response: any, status: number, statusText: string }>}
 */
async function postTournamentWithdrawal(tournamentId, playerId) {
    const params = new URLSearchParams({
        tournamentId: String(tournamentId),
        playerId: String(playerId),
        action: 'racketmanager_confirm_tournament_withdrawal',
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

    const response = await res.json().catch(() => null);
    return {
        ok: res.ok && response?.success !== false,
        response,
        status: res.status,
        statusText: res.statusText,
    };
}

/**
 * Confirm tournament withdrawal. Mirrors legacy behaviour.
 */
export async function confirmTournamentWithdraw() {
    const modalEl = document.querySelector(WITHDRAW_MODAL);
    const tournamentId = document.querySelector('#tournamentId')?.value || document.querySelector('#tournament_id')?.value || '';
    const playerId = document.querySelector('#playerId')?.value || '';
    const withdrawAlert = document.querySelector(WITHDRAW_ALERT);
    const withdrawAlertText = document.querySelector(WITHDRAW_ALERT_TEXT);
    const entryAlert = document.querySelector(ENTRY_ALERT);
    const entryAlertText = document.querySelector(ENTRY_ALERT_TEXT);

    resetAlert(withdrawAlert, withdrawAlertText);
    resetAlert(entryAlert, entryAlertText);

    try {
        const { ok, response, status, statusText } = await postTournamentWithdrawal(tournamentId, playerId);

        if (!ok) {
            handleWithdrawalError(response || { status, statusText }, withdrawAlert);
            return;
        }

        handleWithdrawalSuccess(response?.data ?? '', modalEl, entryAlert, entryAlertText);
    } catch (err) {
        handleWithdrawalError(err, withdrawAlert);
    }
}

let tournamentWithdrawalInitialized = false;

function handleWithdrawalClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') {return;}
    const openBtn = e.target.closest('#tournamentWithdraw, [data-action="withdraw-tournament"]');
    if (openBtn) {
        return openWithdrawalModal(e);
    }
    const confirmBtn = e.target.closest('[data-action="confirm-tournament-withdrawal"]');
    if (confirmBtn) {
        if (typeof e.preventDefault === 'function') {e.preventDefault();}
        return confirmTournamentWithdraw();
    }
}

/**
 * Initialise delegated handlers for tournament withdrawal
 */
export function initializeTournamentWithdrawal() {
    if (!tournamentWithdrawalInitialized) {
        document.addEventListener('click', handleWithdrawalClick);
        tournamentWithdrawalInitialized = true;
    }
}
