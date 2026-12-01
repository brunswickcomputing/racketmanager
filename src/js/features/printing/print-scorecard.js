/**
 * Scorecard printing functionality (modularised legacy Racketmanager.printScoreCard)
 */
import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';

/**
 * Build <head> with current document stylesheets (parity with legacy)
 *
 * @returns {string} HTML head element string
 */
function buildHead() {
    let head = '<html lang=""><head><title>Match Card</title>';
    for (const item of document.styleSheets) {
        try {
            if (item.href) {
                head += '<link rel="stylesheet" type="text/css" href="' + item.href + '" media="all">';
            }
        } catch (_) {
            // Defensive: ignore any inaccessible stylesheet properties in restricted environments
        }
    }
    head += '</head>';
    return head;
}

/**
 * Display error message in feedback notification field
 *
 * @param {string} notifyField - Selector for notification container
 * @param {string} message - Error message to display
 */
function showNotifyError(notifyField, message) {
    const el = typeof notifyField === 'string' ? document.querySelector(notifyField) : notifyField;
    if (el) {
        el.textContent = message;
        el.style.display = '';
        el.classList.add('message-error');
    }
}

/**
 * Fallback writing of HTML content to window when direct head/body assignment fails
 *
 * @param {Window} win - Popup window object
 * @param {string} fullHtml - Combined HTML content
 */
function fallbackPopulateWindow(win, fullHtml) {
    try {
        if (win.document.documentElement) {
            win.document.documentElement.innerHTML = fullHtml;
        } else if (win.document.body) {
            win.document.body.innerHTML = fullHtml;
        }
    } catch (e) {
        console.error(e);
    }
}

/**
 * Populate popup window with match card content and stylesheets
 *
 * @param {Window} win - Popup window object
 * @param {string} content - Match card body HTML
 * @param {string} head - Head element with stylesheets
 * @param {string} foot - Closing tags
 */
function writeMatchCardContent(win, content, head, foot) {
    try {
        win.document.head.innerHTML = head;
        win.document.body.innerHTML = content + foot;
    } catch {
        // Fallback: full document replacement
        fallbackPopulateWindow(win, head + content + foot);
    }
}

/**
 * Handle successful match card retrieval
 *
 * @param {Object} response - AJAX response object
 * @param {string} head - Prebuilt HTML head string
 * @param {string} foot - Prebuilt HTML foot string
 * @param {string} notifyField - Selector for feedback field
 */
function handlePrintSuccess(response, head, foot, notifyField) {
    const matchCardWindow = globalThis.open('about:blank', 'match_card', 'popup, width=800,height=775');
    if (!matchCardWindow) {
        showNotifyError(notifyField, 'Match Card not available - turn off pop blocker and retry');
        return;
    }

    const content = response?.data ? response.data : '';
    writeMatchCardContent(matchCardWindow, content, head, foot);
}

/**
 * Handle failed match card AJAX request
 *
 * @param {Object} response - AJAX failure response object
 * @param {string} notifyField - Selector for feedback field
 */
function handlePrintError(response, notifyField) {
    const dataObj = response?.responseJSON?.data ?? response?.data;
    const dataMsg = typeof dataObj === 'object' && dataObj !== null ? (dataObj.msg || dataObj.message) : dataObj;
    const message = dataMsg
        || response?.responseJSON?.msg
        || response?.msg
        || response?.statusText
        || (typeof response?.message === 'string' && response.message !== 'Failed to fetch' ? response.message : null)
        || 'Request failed';

    showNotifyError(notifyField, message);
}

/**
 * Reset feedback notification container
 *
 * @param {string} selector - Feedback element selector
 */
function resetFeedback(selector) {
    const notifyEl = document.querySelector(selector);
    if (notifyEl) {
        notifyEl.style.display = 'none';
        notifyEl.classList.remove('message-success', 'message-error');
    }
}

/**
 * Build URL-encoded parameters for match card request
 *
 * @param {number|string} matchId - Match ID to print
 * @returns {URLSearchParams}
 */
function buildMatchCardParams(matchId) {
    return new URLSearchParams({
        action: 'racketmanager_match_card',
        matchId: String(matchId),
        security: getAjaxNonce(),
    });
}

/**
 * Parse fetch response to extract JSON or fallback text content
 *
 * @param {Response} response - Fetch response object
 * @returns {Promise<{parsed: any, content: string}>}
 */
async function parseResponsePayload(response) {
    let text = '';
    let parsed = null;
    if (typeof response.text === 'function') {
        text = await response.text();
        try {
            parsed = JSON.parse(text);
        } catch (_) {
            // Raw HTML or non-JSON text response
        }
    } else if (typeof response.json === 'function') {
        try {
            parsed = await response.json();
            text = typeof parsed === 'string' ? parsed : (parsed?.data || JSON.stringify(parsed));
        } catch (_) {
            // Just raw HTML or non-JSON text response
            text = '';
        }
    }

    const content = (parsed && typeof parsed === 'object' && parsed.data !== undefined) ? parsed.data : text;
    return { parsed, content };
}

/**
 * Print scorecard for a match (AJAX-driven, mirrors legacy behaviour)
 *
 * @param {Event} e - Click event
 * @param {number|string} matchId - Match ID to print
 * @returns {Promise<void>}
 */
export async function printScoreCard(e, matchId) {
    e?.preventDefault?.();

    const notifyField = `#feedback-${matchId}`;
    resetFeedback(notifyField);

    const head = buildHead();
    const foot = '</body></html>';
    const params = buildMatchCardParams(matchId);

    try {
        const response = await fetch(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body: params.toString(),
        });

        const { parsed, content } = await parseResponsePayload(response);

        if (!response.ok) {
            handlePrintError({
                statusText: response.statusText,
                responseJSON: (parsed && typeof parsed === 'object') ? parsed : null,
            }, notifyField);
            return;
        }

        if (parsed && typeof parsed === 'object' && parsed.success === false) {
            handlePrintError({ responseJSON: parsed }, notifyField);
            return;
        }

        handlePrintSuccess({ data: content }, head, foot, notifyField);
    } catch (err) {
        handlePrintError(err, notifyField);
    }
}
