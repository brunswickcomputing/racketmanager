/*
 * Messages feature
 * Modularised versions of legacy Racketmanager.getMessage / deleteMessage / deleteMessages
 */

import { handleAjaxError, initializeAjaxError } from '../ajax/handle-ajax-error.js';
import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';

const SELECTORS = {
    messageDisplay: '#messageDetailDisplay',
    messageSummary: (id) => `#message-summary-${id}`,
    messageDetail: '#message_detail',
    errorAlert: '#messagesAlert',
    errorAlertResponse: '#messagesAlertResponse',
    readMessages: '#read-messages',
    unreadMessages: '#unread-messages',
    selectedItems: '.selected',
};

const CLASSES = {
    loading: 'is-loading',
    selected: 'selected',
    read: 'read',
    unread: 'unread',
    deleted: 'deleted', // added
    alerts: ['alert--success', 'alert--warning', 'alert--danger'],
};

const ACTION_GET_MESSAGE = 'racketmanager_get_message';
const ACTION_DELETE_MESSAGE = 'racketmanager_delete_message';
const CONFIRM_DELETE_MESSAGE = 'Are you sure you want to delete this message?';

/**
 * Adjust counter element text value by a numeric delta
 * @param {string} selector
 * @param {number} delta
 */
function adjustCounter(selector, delta) {
    const el = document.querySelector(selector);
    if (!el) {return;}
    const current = Number.parseInt(el.textContent || '0', 10) || 0;
    el.textContent = String(current + delta);
}

/**
 * Deselect previous selection and mark target message as selected and read
 * @param {number|string} messageId
 */
function selectMessageItem(messageId) {
    document.querySelectorAll(SELECTORS.selectedItems).forEach((el) => {
        el.classList.remove(CLASSES.selected);
    });

    const messageRef = document.querySelector(SELECTORS.messageSummary(messageId));
    if (messageRef) {
        messageRef.classList.add(CLASSES.selected, CLASSES.read);
        messageRef.classList.remove(CLASSES.unread);
    }
}

/**
 * Reset and hide the notification field
 * @param {HTMLElement|null} notifyField
 */
function resetNotificationField(notifyField) {
    if (!notifyField) {return;}
    notifyField.classList.remove(...CLASSES.alerts);
    if ('value' in notifyField) {notifyField.value = '';}
    notifyField.innerHTML = '';
    notifyField.style.display = 'none';
}

/**
 * Render error in alert container
 * @param {object|Error} error
 * @param {HTMLElement|null} errorField
 * @param {string} responseSelector
 */
function displayMessageError(error, errorField, responseSelector) {
    handleAjaxError(error, responseSelector, errorField);
    if (errorField) {
        errorField.style.display = '';
    }
}

/**
 * Request message data from WordPress AJAX endpoint
 * @param {number|string} messageId
 * @returns {Promise<{res: Response, response: object|null}>}
 */
async function fetchMessage(messageId) {
    const params = new URLSearchParams({
        message_id: String(messageId),
        action: ACTION_GET_MESSAGE,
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
    return { res, response };
}

/**
 * Fetch and display a single message
 * @param {Event} [event]
 * @param {number|string} messageId
 */
export async function getMessage(event, messageId) {
    event?.preventDefault?.();

    const messageDisplay = document.querySelector(SELECTORS.messageDisplay);
    if (messageDisplay) {messageDisplay.classList.add(CLASSES.loading);}

    selectMessageItem(messageId);

    const notifyField = document.querySelector(SELECTORS.messageDetail);
    resetNotificationField(notifyField);

    const errorField = document.querySelector(SELECTORS.errorAlert);
    if (errorField) {errorField.style.display = 'none';}

    try {
        const { res, response } = await fetchMessage(messageId);

        if (!res.ok || response?.success === false) {
            const errorData = response || { status: res.status, statusText: res.statusText };
            displayMessageError(errorData, errorField, SELECTORS.errorAlertResponse);
            return;
        }

        const data = response?.data || {};
        if (notifyField) {
            notifyField.innerHTML = data.output ?? '';
            notifyField.style.display = '';
        }

        if (String(data.status) === '1') {
            adjustCounter(SELECTORS.readMessages, 1);
            adjustCounter(SELECTORS.unreadMessages, -1);
        }
    } catch (err) {
        displayMessageError(err, errorField, SELECTORS.errorAlertResponse);
    } finally {
        if (messageDisplay) {messageDisplay.classList.remove(CLASSES.loading);}
    }
}
/**
 * Send request to delete a message via WordPress AJAX endpoint
 * @param {number|string} messageId
 * @returns {Promise<{res: Response, response: object|null}>}
 */
async function requestDeleteMessage(messageId) {
    const params = new URLSearchParams({
        message_id: String(messageId),
        action: ACTION_DELETE_MESSAGE,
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
    return { res, response };
}
/**
 * Delete a single message
 * @param {Event} [event]
 * @param {number|string} messageId
 */
export async function deleteMessage(event, messageId) {
    event?.preventDefault?.();

    if (!confirm(CONFIRM_DELETE_MESSAGE)) {
        return;
    }

    clearSelection();

    const messageRef = document.querySelector(SELECTORS.messageSummary(messageId));
    if (messageRef) {
        messageRef.classList.add(CLASSES.deleted);
    }

    const notifyField = document.querySelector(SELECTORS.messageDetail);
    resetNotificationField(notifyField);

    const errorField = document.querySelector(SELECTORS.errorAlert);
    if (errorField) {
        errorField.style.display = 'none';
    }

    try {
        const { res, response } = await requestDeleteMessage(messageId);

        if (!res.ok || response?.success === false) {
            const errorData = response || { status: res.status, statusText: res.statusText };
            displayMessageError(errorData, errorField, SELECTORS.errorAlertResponse);
            return;
        }

        const data = response?.data || {};
        if (data.success !== false && messageRef) {
            messageRef.style.display = 'none';
        }
        if (notifyField) {
            notifyField.innerHTML = data.output ?? '';
            notifyField.style.display = '';
        }
    } catch (err) {
        displayMessageError(err, errorField, SELECTORS.errorAlertResponse);
    }
}
const ACTION_DELETE_MESSAGES = 'racketmanager_delete_messages';
const CONFIRM_DELETE_MESSAGES = 'Are you sure you want to delete these messages?';

/**
 * Deselect all currently selected message items
 */
function clearSelection() {
    document.querySelectorAll(SELECTORS.selectedItems).forEach((el) => {
        el.classList.remove(CLASSES.selected);
    });
}

/**
 * Dispatch AJAX request to delete multiple messages
 * @param {HTMLFormElement|null} formEl
 * @returns {Promise<{res: Response, response: object|null}>}
 */
async function requestDeleteMessages(formEl) {
    const params = formEl ? new URLSearchParams(new FormData(formEl)) : new URLSearchParams();
    params.set('action', ACTION_DELETE_MESSAGES);
    if (!params.has('security')) {
        params.set('security', getAjaxNonce());
    }

    const res = await fetch(getAjaxUrl(), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: params.toString(),
    });

    const response = await res.json().catch(() => null);
    return { res, response };
}

/**
 * Hide deleted message elements and reset category message count
 * @param {string} [type]
 */
function updateMessageViewOnBulkDelete(type) {
    if (!type) {return;}
    document.querySelectorAll(`.${type}`).forEach((el) => {
        el.style.display = 'none';
    });
    const messageCountEl = document.querySelector(`#${type}-messages`);
    if (messageCountEl) {
        messageCountEl.textContent = '0';
    }
}

/**
 * Delete multiple messages via a form link/button
 * @param {Event} [event]
 * @param {HTMLAnchorElement|HTMLButtonElement} link - element inside a form
 */
export async function deleteMessages(event, link) {
    event?.preventDefault?.();

    if (!confirm(CONFIRM_DELETE_MESSAGES)) {
        return;
    }

    clearSelection();

    const notifyField = document.querySelector(SELECTORS.messageDetail);
    resetNotificationField(notifyField);

    const errorField = document.querySelector(SELECTORS.errorAlert);
    if (errorField) {
        errorField.style.display = 'none';
    }

    try {
        const { res, response } = await requestDeleteMessages(link?.form);

        if (!res.ok || response?.success === false) {
            const errorData = response || { status: res.status, statusText: res.statusText };
            displayMessageError(errorData, errorField, SELECTORS.errorAlertResponse);
            return;
        }

        const data = response?.data || {};
        if (data.success !== false) {
            updateMessageViewOnBulkDelete(data.type);
        }

        if (notifyField) {
            notifyField.innerHTML = data.output ?? '';
            notifyField.style.display = '';
        }
    } catch (err) {
        displayMessageError(err, errorField, SELECTORS.errorAlertResponse);
    }
}

let messagesInitialized = false;

function handleMessagesClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') {return;}

    const summary = e.target.closest('.message-summary');
    if (summary) {
        const messageId = summary.dataset.messageId;
        return getMessage(e, messageId);
    }

    const delSingle = e.target.closest('#deleteMessage');
    if (delSingle) {
        const messageId = delSingle.dataset.msgId;
        return deleteMessage(e, messageId);
    }

    const delMulti = e.target.closest('#deleteMessages');
    if (delMulti) {
        return deleteMessages(e, delMulti);
    }
}

/**
 * Initialise the Messages feature and expose compatible globals.
 * This preserves backward compatibility with templates calling Racketmanager.getMessage()
 */
export function initializeMessages() {
    initializeAjaxError();

    if (!messagesInitialized) {
        document.addEventListener('click', handleMessagesClick);
        messagesInitialized = true;
    }
}
