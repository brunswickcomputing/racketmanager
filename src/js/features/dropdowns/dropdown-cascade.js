/**
 * Dropdown cascade requests and delegated change event handlers for admin post-edit meta boxes and screens.
 *
 * @module features/dropdowns/dropdown-cascade
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { getDataAttr } from '../../utils/dom-utils.js';

const DROPDOWN_ACTION_MAP = Object.freeze(Object.assign(Object.create(null), {
    'get-event-dropdown': 'getEventDropdown',
    'get-league-dropdown': 'getLeagueDropdown',
    'get-season-dropdown': 'getSeasonDropdown',
}));

const activeRequests = new Map();

const DESCENDANT_TARGETS = Object.freeze({
    '#events': ['#leagues', '#seasons', '#matches'],
    '#leagues': ['#seasons', '#matches'],
    '#seasons': ['#matches'],
});

function cancelTargetRequest(targetSelector) {
    const targetState = activeRequests.get(targetSelector);
    if (targetState) {
        targetState.id += 1;
        if (targetState.controller) {
            targetState.controller.abort();
            targetState.controller = null;
        }
    }
}

/**
 * Reset active dropdown request tracking (primarily for testing).
 */
export function _resetDropdownRequests() {
    activeRequests.forEach((state) => {
        if (state.controller) {
            state.controller.abort();
        }
    });
    activeRequests.clear();
}

function prepareDropdownTargets(targetSelector) {
    const notifyEl = document.querySelector(targetSelector);
    if (notifyEl) {
        notifyEl.classList.remove('message-error');
    }

    const descendants = DESCENDANT_TARGETS[targetSelector];
    if (descendants) {
        for (const descendant of descendants) {
            cancelTargetRequest(descendant);
            const descendantEl = document.querySelector(descendant);
            if (descendantEl) {
                descendantEl.style.display = 'none';
                descendantEl.classList.remove('message-error');
            }
        }
    }
    return notifyEl;
}

function advanceTargetRequestState(targetSelector) {
    let targetState = activeRequests.get(targetSelector);
    if (!targetState) {
        targetState = { id: 0, controller: null };
        activeRequests.set(targetSelector, targetState);
    }
    targetState.id += 1;
    const currentRequestId = targetState.id;

    if (targetState.controller) {
        targetState.controller.abort();
    }
    const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    targetState.controller = controller;

    return { targetState, currentRequestId, controller };
}

function buildDropdownSearchParams(postData) {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(postData)) {
        if (value !== undefined && value !== null) {
            params.append(key, String(value));
        }
    }
    params.append('security', getAjaxNonce());
    return params.toString();
}

function renderDropdownResponseError(notifyEl, res, json) {
    if (!notifyEl) return;
    const fallback = res.statusText || 'Error';
    let errorText = fallback;
    if (json?.data !== undefined) {
        errorText = json.data;
    }
    notifyEl.textContent = errorText;
    notifyEl.classList.add('message-error');
}

function renderDropdownSuccess(notifyEl, json) {
    if (!notifyEl) return;
    let htmlContent = '';
    if (json?.data !== undefined) {
        htmlContent = json.data;
    }
    notifyEl.innerHTML = htmlContent;
}

function handleDropdownCatch(err, notifyEl, targetState, currentRequestId) {
    if (err?.name === 'AbortError') {
        return;
    }
    if (targetState.id !== currentRequestId) {
        return;
    }
    if (notifyEl) {
        notifyEl.textContent = err?.message || 'Error';
        notifyEl.classList.add('message-error');
    }
}

function cleanupDropdownRequest(notifyEl, targetState, currentRequestId, controller) {
    if (targetState.id !== currentRequestId) {
        return;
    }
    if (notifyEl) {
        notifyEl.style.display = '';
    }
    if (targetState.controller === controller) {
        targetState.controller = null;
    }
}

async function safeParseJson(res) {
    try {
        return await res.json();
    } catch {
        return null;
    }
}

/**
 * Post an admin AJAX request for dropdown cascade and render response into target element.
 *
 * @param {string} targetSelector
 * @param {Record<string, string|number>} postData
 * @returns {Promise<void>}
 */
async function postDropdownRequest(targetSelector, postData) {
    const notifyEl = prepareDropdownTargets(targetSelector);

    if (typeof window === 'undefined' || typeof fetch !== 'function') {
        return;
    }

    const { targetState, currentRequestId, controller } = advanceTargetRequestState(targetSelector);
    const body = buildDropdownSearchParams(postData);

    try {
        const fetchOptions = {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body,
        };
        if (controller) {
            fetchOptions.signal = controller.signal;
        }

        const res = await fetch(getAjaxUrl(), fetchOptions);
        if (targetState.id !== currentRequestId) return;

        const json = await safeParseJson(res);
        if (targetState.id !== currentRequestId) return;

        if (!res.ok) {
            renderDropdownResponseError(notifyEl, res, json);
            return;
        }

        renderDropdownSuccess(notifyEl, json);
    } catch (err) {
        handleDropdownCatch(err, notifyEl, targetState, currentRequestId);
    } finally {
        cleanupDropdownRequest(notifyEl, targetState, currentRequestId, controller);
    }
}

/**
 * Fetch and render event dropdown for a given competition.
 *
 * @param {string|number} competition_id
 * @returns {Promise<void>}
 */
export function getEventDropdown(competition_id) {
    const leaguesEl = document.querySelector('#leagues');
    if (leaguesEl) leaguesEl.style.display = 'none';
    const seasonsEl = document.querySelector('#seasons');
    if (seasonsEl) seasonsEl.style.display = 'none';
    const matchesEl = document.querySelector('#matches');
    if (matchesEl) matchesEl.style.display = 'none';

    return postDropdownRequest('#events', {
        competition_id,
        action: 'racketmanager_get_event_dropdown',
    });
}

/**
 * Fetch and render league dropdown for a given event.
 *
 * @param {string|number} event_id
 * @returns {Promise<void>}
 */
export function getLeagueDropdown(event_id) {
    const seasonsEl = document.querySelector('#seasons');
    if (seasonsEl) seasonsEl.style.display = 'none';
    const matchesEl = document.querySelector('#matches');
    if (matchesEl) matchesEl.style.display = 'none';

    return postDropdownRequest('#leagues', {
        event_id,
        action: 'racketmanager_get_league_dropdown',
    });
}

/**
 * Fetch and render season dropdown for a given league.
 *
 * @param {string|number} league_id
 * @returns {Promise<void>}
 */
export function getSeasonDropdown(league_id) {
    const matchesEl = document.querySelector('#matches');
    if (matchesEl) matchesEl.style.display = 'none';

    return postDropdownRequest('#seasons', {
        league_id,
        action: 'racketmanager_get_season_dropdown',
    });
}

/**
 * Fetch and render match dropdown for a given league and season.
 *
 * @param {string|number} league_id
 * @param {string|number} season
 * @returns {Promise<void>}
 */
export function getMatchDropdown(league_id, season) {
    return postDropdownRequest('#matches', {
        league_id,
        season,
        action: 'racketmanager_get_match_dropdown',
    });
}

/**
 * Invoke a method on window.Racketmanager if available.
 *
 * @param {string} method
 * @param {...*} args
 */
export function invokeRacketmanagerMethod(method, ...args) {
    if (window.Racketmanager && typeof window.Racketmanager[method] === 'function') {
        window.Racketmanager[method](...args);
    }
}

/**
 * Handle delegated change event for dropdown cascade actions.
 *
 * @param {Event} e
 */
export function handleDropdownChange(e) {
    const target = e.target;
    const el = target && typeof target.closest === 'function' ? target.closest('[data-action]') : null;
    if (!el) return;

    const action = getDataAttr(el, 'action');
    if (!action) return;

    if (action === 'get-match-dropdown') {
        const leagueId = getDataAttr(el, 'leagueId');
        invokeRacketmanagerMethod('getMatchDropdown', leagueId, el.value);
        return;
    }

    const method = DROPDOWN_ACTION_MAP[action];
    if (method) {
        invokeRacketmanagerMethod(method, el.value);
    }
}

/**
 * Register delegated change events for dropdown cascade actions.
 *
 * @param {Document|HTMLElement} [root=document]
 */
export function registerDropdownCascades(root = document) {
    if (!root || typeof root.addEventListener !== 'function') return;
    if (root.__rmDropdownCascadesRegistered) return;
    root.__rmDropdownCascadesRegistered = true;

    root.addEventListener('change', handleDropdownChange);
}

export { registerDropdownCascades as initializeDropdownCascades };
