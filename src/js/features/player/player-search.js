/**
 * Player Search - Modularized
 * Implements delegated submit handler for the Players page search form.
 */

import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { destroyAutocompletesInContainer } from '../autocomplete';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const FORM_SELECTOR = '#playerSearch';
const INPUT_SELECTOR = '#search_string';
const RESULTS_CONTAINER = '#searchResultsContainer';
const CONTENT_CONTAINER = '#playerSearchContent';
const PAGE_TAB_CONTAINER = '#pageContentTab';
const ERROR_FIELD = '#headerResponse';
const ERROR_RESPONSE = '#headerResponseText';

/**
 * Returns the base URL for the current global location, including the protocol,
 * hostname, and pathname when a valid absolute URL is available.
 * Falls back to the current pathname, or "/" if the location is unavailable.
 *
 * @return {string} The resolved base URL or fallback path.
 */
function getBaseUrl() {
    try {
        const url = new URL(globalThis.location.href);
        return url.protocol + '//' + url.hostname + url.pathname;
    } catch {
        return globalThis.location?.pathname || '/';
    }
}

/**
 * Updates the browser history with a URL containing the provided search query.
 *
 * @param {string} q The search query to append to the current base URL.
 * @return {void} This function does not return a value.
 */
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

/**
 * Resets the search interface by clearing the results container and hiding the error field when they are provided.
 *
 * @param {HTMLElement|null|undefined} resultsContainer - The element containing search results to clear.
 * @param {HTMLElement|null|undefined} errorField - The element used to display search errors to hide.
 * @return {void}
 */
function resetSearchUI(resultsContainer, errorField) {
    if (resultsContainer) {
        resultsContainer.innerHTML = '';
    }
    if (errorField) {
        errorField.style.display = 'none';
    }
}

/**
 * Builds the player search request URL using the provided search value.
 *
 * @param {string} searchVal The search value to encode and include in the request URL.
 * @return {{url: string, encoded: string}} An object containing the generated request URL and the encoded search value.
 */
function buildSearchUrl(searchVal) {
    const encoded = encodeURI(searchVal);
    const baseUrl = getAjaxUrl();
    const nonce = getAjaxNonce();
    return {
        url: `${baseUrl}?search_string=${encoded}&action=racketmanager_search_players&security=${nonce}`,
        encoded,
    };
}

/**
 * Displays a search-related error and makes the provided error field visible when available.
 *
 * @param {*} error - The error object or response returned from the failed search request.
 * @param {HTMLElement} errorField - The element used to display the search error message.
 * @return {void}
 */
function displaySearchError(error, errorField) {
    handleAjaxError(error, ERROR_RESPONSE, ERROR_FIELD);
    if (errorField) {
        errorField.style.display = '';
    }
}

/**
 * Renders search result markup into the provided container.
 *
 * Destroys any autocomplete instances within the container before replacing its
 * contents, makes the container visible, and dispatches a content-loaded event
 * for the updated content. If no container is provided, no action is taken.
 *
 * @param {HTMLElement|null|undefined} resultsContainer The container element that will receive the rendered search results.
 * @param {string} html The HTML markup to render inside the result container.
 * @return {undefined} This function does not return a value.
 */
function renderSearchResults(resultsContainer, html) {
    if (resultsContainer) {
        destroyAutocompletesInContainer(resultsContainer);
        resultsContainer.innerHTML = html;
        resultsContainer.style.display = '';
        dispatchContentLoaded(resultsContainer);
    }
}

/**
 * Executes a player search from the current input value, updates the search UI,
 * fetches matching results, renders the returned markup, and records the query
 * in browser history when the request succeeds.
 *
 * @param {Event} event - The triggering event. If it provides preventDefault, the default action is prevented.
 * @return {Promise<void>} A promise that resolves when the search request and UI updates have completed.
 */
export async function executePlayerSearch(event) {
    if (typeof event?.preventDefault === 'function') {
        event.preventDefault();
    }

    const resultsContainer = document.querySelector(RESULTS_CONTAINER);
    const errorField = document.querySelector(ERROR_FIELD);
    const contentContainer = document.querySelector(CONTENT_CONTAINER);
    const inputEl = document.querySelector(INPUT_SELECTOR);

    resetSearchUI(resultsContainer, errorField);

    const searchVal = inputEl?.value;
    if (!searchVal) {
        return;
    }

    const { url, encoded } = buildSearchUrl(searchVal);

    contentContainer?.classList.add('is-loading');

    try {
        const res = await fetch(url, {
            method: 'GET',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!res.ok) {
            displaySearchError({ status: res.status, statusText: res.statusText }, errorField);
            return;
        }

        const html = await res.text();
        renderSearchResults(resultsContainer, html);
        pushQueryToHistory(encoded);
    } catch (err) {
        displaySearchError(err, errorField);
    } finally {
        contentContainer?.classList.remove('is-loading');
    }
}

let playerSearchInitialized = false;

/**
 * Handles a player search submit event by verifying that the event target belongs
 * to a matching search form before delegating the search execution.
 *
 * @param {Event} e - The submit event to handle.
 * @return {*} The result of executing the player search, or undefined if the event target is invalid or no matching form is found.
 */
function handlePlayerSearchSubmit(e) {
    if (!e?.target || typeof e.target.closest !== 'function') {return;}
    const form = e.target.closest(FORM_SELECTOR);
    if (!form) {return;}
    return executePlayerSearch(e);
}

/**
 * Initialises player search form handling by registering the submit event listener once.
 *
 * @return {void}
 */
export function initializePlayerSearch() {
    if (!playerSearchInitialized) {
        document.addEventListener('submit', handlePlayerSearchSubmit);
        playerSearchInitialized = true;
    }
}
