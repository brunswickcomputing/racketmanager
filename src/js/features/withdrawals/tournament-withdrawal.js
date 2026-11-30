/**
 * Tournament Withdrawal (Phase 6)
 * Modularise legacy Racketmanager.withdrawTournament and Racketmanager.confirmTournamentWithdraw
 * - Uses centralised AJAX utilities and error handling
 * - Provides delegated handlers (no globals/back-compat)
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { updateTotalPrice } from '../pricing/pricing.js';
import { checkToggle } from '../modals/index.js';
import { showModal, hideModal } from '../modals/modal-utils.js';
import { destroyAutocompletesInContainer } from '../autocomplete/index.js';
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
    if (event && typeof event.preventDefault === 'function') event.preventDefault();

    const listContainer = document.querySelector(LIST_CONTAINER);
    if (listContainer) listContainer.classList.add('is-loading');

    const eventsEntered = document.querySelector('#eventsEntered')?.value || '';
    const tournamentId = document.querySelector('#tournamentId')?.value || document.querySelector('#tournament_id')?.value || '';
    const playerId = document.querySelector('#playerId')?.value || '';

    const modalEl = document.querySelector(WITHDRAW_MODAL);
    const withdrawAlert = document.querySelector(WITHDRAW_ALERT);
    if (withdrawAlert) withdrawAlert.style.display = 'none';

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
        if (listContainer) listContainer.classList.remove('is-loading');

        if (!res.ok) {
            handleAjaxError({ status: res.status, statusText: res.statusText }, ENTRY_ALERT_TEXT, ENTRY_ALERT);
            const entryAlert = document.querySelector(ENTRY_ALERT);
            if (entryAlert) entryAlert.style.display = '';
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
        if (listContainer) listContainer.classList.remove('is-loading');
        handleAjaxError(err, ENTRY_ALERT_TEXT, ENTRY_ALERT);
        const entryAlert = document.querySelector(ENTRY_ALERT);
        if (entryAlert) entryAlert.style.display = '';
    }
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

    // Reset alerts
    if (withdrawAlert) {
        withdrawAlert.style.display = 'none';
        withdrawAlert.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
    if (withdrawAlertText) withdrawAlertText.innerHTML = '';
    if (entryAlert) {
        entryAlert.style.display = 'none';
        entryAlert.classList.remove('alert--success', 'alert--warning', 'alert--danger');
    }
    if (entryAlertText) entryAlertText.innerHTML = '';

    const params = new URLSearchParams({
        tournamentId: String(tournamentId),
        playerId: String(playerId),
        action: 'racketmanager_confirm_tournament_withdrawal',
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

        const response = await res.json().catch(() => null);

        if (!res.ok || (response && response.success === false)) {
            handleAjaxError(response || { status: res.status, statusText: res.statusText }, WITHDRAW_ALERT_TEXT, WITHDRAW_ALERT);
            if (withdrawAlert) withdrawAlert.style.display = '';
            return;
        }

        // Uncheck each entered event and trigger UI updates
        const eventsEntered = document.querySelectorAll('input:checked.form-check--event');
        for (const element of eventsEntered) {
            element.checked = false;
            try {
                checkToggle(element, null);
            } catch (e) {
                console.error(e);
            }
        }

        // Success alert
        if (entryAlert) entryAlert.classList.add('alert--success');
        if (entryAlertText) entryAlertText.innerHTML = response?.data ?? '';

        // Update totals via modular pricing
        try {
            updateTotalPrice();
        } catch (e) {
            console.error(e);
        }

        // Hide modal and show success
        if (modalEl) hideModal(modalEl);
        if (entryAlert) entryAlert.style.display = '';
    } catch (err) {
        handleAjaxError(err, WITHDRAW_ALERT_TEXT, WITHDRAW_ALERT);
        if (withdrawAlert) withdrawAlert.style.display = '';
    }
}

let tournamentWithdrawalInitialized = false;

function handleWithdrawalClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') return;
    const openBtn = e.target.closest('#tournamentWithdraw, [data-action="withdraw-tournament"]');
    if (openBtn) {
        return openWithdrawalModal(e);
    }
    const confirmBtn = e.target.closest('[data-action="confirm-tournament-withdrawal"]');
    if (confirmBtn) {
        if (typeof e.preventDefault === 'function') e.preventDefault();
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
