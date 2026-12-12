/**
 * AJAX Error Handler - Modularized
 * Provides a centralised error handling function compatible with legacy usage.
 */

import { logger, recordEvent } from '../../utils/logger.js';

/**
 * Safely resolve a target element from a selector string or element.
 *
 * @param {string|HTMLElement|object} selector
 * @returns {HTMLElement|null}
 */
function resolveTarget(selector) {
    if (!selector || typeof document === 'undefined') {return null;}
    if (typeof selector !== 'string') {
        if (selector?.[0] instanceof HTMLElement) {
            return selector instanceof HTMLElement ? selector : selector[0];
        } else {
            return selector instanceof HTMLElement ? selector : null;
        }
    }
    if (selector.startsWith('#')) {
        const id = selector.slice(1);
        return document.getElementById(id);
    }
    return document.querySelector(selector);
}

/**
 * Safely extract data payload from response.
 * Handles jqXHR ({ responseJSON: { data } } or { responseJSON }),
 * fetch parsed JSON ({ success, data }), or direct payload ({ msg, err_flds, ... }).
 *
 * @param {object} response
 * @returns {any}
 */
export function extractData(response) {
    if (!response || typeof response !== 'object') {return null;}
    if (response.responseJSON?.data !== undefined) {return response.responseJSON.data;}
    if (response.responseJSON !== undefined) {return response.responseJSON;}
    if (response.data !== undefined) {return response.data;}
    return response;
}

/**
 * Safely extract a message from an AJAX error response.
 * Prefers server-provided JSON payloads, falls back to statusText.
 * Handles jqXHR, fetch JSON, and native error shapes.
 *
 * @param {object} response
 * @returns {string}
 */
const DEFAULT_ERROR_MESSAGE = 'Request failed';

function isNonEmptyString(value) {
    return typeof value === 'string' && value !== '';
}

function extractMessageProperty(target) {
    if (!target || typeof target !== 'object') {
        return null;
    }
    if (isNonEmptyString(target.msg)) {
        return target.msg;
    }
    if (isNonEmptyString(target.message)) {
        return target.message;
    }
    return null;
}

export function extractMessage(response) {
    const data = extractData(response);

    if (isNonEmptyString(data)) {
        return data;
    }

    const message = extractMessageProperty(data) || extractMessageProperty(response);
    if (message) {
        return message;
    }

    if (data && typeof data === 'object' && data !== response) {
        try {
            return JSON.stringify(data);
        } catch (_) {
            return response?.statusText || DEFAULT_ERROR_MESSAGE;
        }
    }

    return response?.statusText || DEFAULT_ERROR_MESSAGE;
}
/**
 * Apply field-level validation error classes and feedback text,
 * returning any messages that could not be displayed adjacent to fields.
 *
 * @param {object} [data]
 * @returns {string[]}
 */
export function applyFieldValidation(data) {
    const extraMessages = [];
    if (!data || typeof data !== 'object' || typeof document === 'undefined') {
        return extraMessages;
    }

    const payload = (Array.isArray(data.err_flds) && Array.isArray(data.err_msgs))
        ? data
        : (extractData(data) || data);

    if (!Array.isArray(payload?.err_flds) || !Array.isArray(payload?.err_msgs)) {
        return extraMessages;
    }

    for (let i = 0; i < payload.err_flds.length; i++) {
        const fieldId = payload.err_flds[i];
        const fieldEl = document.getElementById(fieldId);
        if (fieldEl) {
            fieldEl.classList.add('is-invalid');
        }

        const feedbackEl = document.getElementById(fieldId + 'Feedback');
        if (feedbackEl) {
            feedbackEl.innerHTML = payload.err_msgs[i] ?? '';
        } else if (payload.err_msgs[i]) {
            extraMessages.push(payload.err_msgs[i]);
        }
    }

    return extraMessages;
}

/**
 * Centralized AJAX error handler.
 * - Writes a message into alertTextField (HTML)
 * - Adds alert--danger to alertField
 * - Applies field-level validation feedback if provided by server
 *
 * @param {object} response
 * @param {string|HTMLElement} alertTextField - selector or element for text container
 * @param {string|HTMLElement} alertField - selector or element for alert container
 */
export function handleAjaxError(response, alertTextField, alertField) {
    let message = extractMessage(response);
    const data = extractData(response);
    const extraMessages = applyFieldValidation(data);

    if (extraMessages.length > 0) {
        message += '<br>' + extraMessages.join('<br>');
    }

    // Log centrally (no PII)
    try {
        logger.error('AJAX error', {
            status: response?.status,
            statusText: response?.statusText,
            url: response?.responseURL || response?.url,
        });
        recordEvent('ajax_error', {
            status: response?.status,
        });
    } catch (e) {
        console.error(e);
    }

    const textTarget = resolveTarget(alertTextField);
    if (textTarget) {
        textTarget.innerHTML = message;
    }

    const alertTarget = resolveTarget(alertField);
    if (alertTarget) {
        alertTarget.classList.add('alert--danger');
    }
}

/**
 * Attach the handler to the global namespace for legacy compatibility.
 */
export function initializeAjaxError() {
    globalThis.Racketmanager = globalThis.Racketmanager || {};
    globalThis.Racketmanager.handleAjaxError = handleAjaxError;
}
