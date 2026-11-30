/**
 * Player Search - Modularized
 * Implements delegated submit handler for the Players page search form.
 */

import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { destroyAutocompletesInContainer } from '../autocomplete/index.js';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const FORM_SELECTOR = '#playerSearch';
const INPUT_SELECTOR = '#search_string';
const RESULTS_CONTAINER = '#searchResultsContainer';
const CONTENT_CONTAINER = '#playerSearchContent';
const PAGE_TAB_CONTAINER = '#pageContentTab';
const ERROR_FIELD = '#headerResponse';
const ERROR_RESPONSE = '#headerResponseText';

function getBaseUrl() {
    try {
        const url = new URL(globalThis.location.href);
        return url.protocol + '//' + url.hostname + url.pathname;
    } catch {
        return globalThis.location?.pathname || '/';
    }
}

function pushQueryToHistory(q) {
    try {
        const base = getBaseUrl();
        const newUri = `${base}?q=${q}`;
        const pageTab = document.querySelector(PAGE_TAB_CONTAINER);
        const state = pageTab ? pageTab.innerHTML : '';
        if (globalThis.history && typeof globalThis.history.pushState === 'function') {
            globalThis.history.pushState(state, '', newUri.toString());
        }
    } catch (_) {
        // Best-effort history update: ignore pushState failures (e.g. sandboxed iframes or quota limits) so search results remain visible
    }
}

export async function executePlayerSearch(event) {
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }

    const resultsContainer = document.querySelector(RESULTS_CONTAINER);
    const errorField = document.querySelector(ERROR_FIELD);
    const contentContainer = document.querySelector(CONTENT_CONTAINER);
    const inputEl = document.querySelector(INPUT_SELECTOR);

    // Clear previous results and errors
    if (resultsContainer) resultsContainer.innerHTML = '';
    if (errorField) errorField.style.display = 'none';

    const searchVal = inputEl?.value;
    if (!searchVal) {
        return; // nothing to search
    }

    const encoded = encodeURI(searchVal);
    const baseUrl = getAjaxUrl();
    const ajaxURL = `${baseUrl}?search_string=${encoded}&action=racketmanager_search_players&security=${getAjaxNonce()}`;

    if (contentContainer) contentContainer.classList.add('is-loading');

    try {
        const res = await fetch(ajaxURL, {
            method: 'GET',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (contentContainer) contentContainer.classList.remove('is-loading');

        if (!res.ok) {
            handleAjaxError({ status: res.status, statusText: res.statusText }, ERROR_RESPONSE, ERROR_FIELD);
            if (errorField) errorField.style.display = '';
            return;
        }

        const html = await res.text();
        if (resultsContainer) {
            destroyAutocompletesInContainer(resultsContainer);
            resultsContainer.innerHTML = html;
            resultsContainer.style.display = '';
            dispatchContentLoaded(resultsContainer);
        }
        pushQueryToHistory(encoded);
    } catch (err) {
        if (contentContainer) contentContainer.classList.remove('is-loading');
        handleAjaxError(err, ERROR_RESPONSE, ERROR_FIELD);
        if (errorField) errorField.style.display = '';
    }
}

let playerSearchInitialized = false;

function handlePlayerSearchSubmit(e) {
    if (!e?.target || typeof e.target.closest !== 'function') return;
    const form = e.target.closest(FORM_SELECTOR);
    if (!form) return;
    return executePlayerSearch(e);
}

export function initializePlayerSearch() {
    if (!playerSearchInitialized) {
        document.addEventListener('submit', handlePlayerSearchSubmit);
        playerSearchInitialized = true;
    }
}
