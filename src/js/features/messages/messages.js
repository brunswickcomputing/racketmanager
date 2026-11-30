/*
 * Messages feature
 * Modularised versions of legacy Racketmanager.getMessage / deleteMessage / deleteMessages
 */

import { handleAjaxError, initializeAjaxError } from '../ajax/handle-ajax-error.js';
import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';

/**
 * Fetch and display a single message
 * @param {Event} [event]
 * @param {number|string} messageId
 */
export async function getMessage(event, messageId) {
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }
    const messageDisplay = document.querySelector('#messageDetailDisplay');
    if (messageDisplay) messageDisplay.classList.add('is-loading');

    document.querySelectorAll('.selected').forEach((el) => el.classList.remove('selected'));

    const messageRef = document.querySelector(`#message-summary-${messageId}`);
    if (messageRef) {
        messageRef.classList.add('selected', 'read');
        messageRef.classList.remove('unread');
    }

    const notifyField = document.querySelector('#message_detail');
    if (notifyField) {
        notifyField.classList.remove('alert--success', 'alert--warning', 'alert--danger');
        if ('value' in notifyField) notifyField.value = '';
        notifyField.innerHTML = '';
        notifyField.style.display = 'none';
    }

    const errorField = document.querySelector('#messagesAlert');
    const errorResponse = '#messagesAlertResponse';
    if (errorField) errorField.style.display = 'none';

    const params = new URLSearchParams({
        message_id: String(messageId),
        action: 'racketmanager_get_message',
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
            handleAjaxError(response || { status: res.status, statusText: res.statusText }, errorResponse, errorField);
            if (errorField) errorField.style.display = '';
        } else {
            const data = response?.data || {};
            if (notifyField) {
                notifyField.innerHTML = data.output ?? '';
            }
            if (String(data.status) === '1') {
                const readMessagesEl = document.querySelector('#read-messages');
                if (readMessagesEl) {
                    const count = (parseInt(readMessagesEl.textContent || '0', 10) || 0) + 1;
                    readMessagesEl.textContent = String(count);
                }
                const unreadMessagesEl = document.querySelector('#unread-messages');
                if (unreadMessagesEl) {
                    const count = (parseInt(unreadMessagesEl.textContent || '0', 10) || 0) - 1;
                    unreadMessagesEl.textContent = String(count);
                }
            }
            if (notifyField) notifyField.style.display = '';
        }
    } catch (err) {
        handleAjaxError(err, errorResponse, errorField);
        if (errorField) errorField.style.display = '';
    } finally {
        if (messageDisplay) messageDisplay.classList.remove('is-loading');
    }
}

/**
 * Delete a single message
 * @param {Event} [event]
 * @param {number|string} messageId
 */
export async function deleteMessage(event, messageId) {
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }
    if (confirm('Are you sure you want to delete this message?') !== true) {
        return;
    }

    document.querySelectorAll('.selected').forEach((el) => el.classList.remove('selected'));

    const messageRef = document.querySelector(`#message-summary-${messageId}`);
    if (messageRef) messageRef.classList.add('deleted');

    const notifyField = document.querySelector('#message_detail');
    if (notifyField) {
        notifyField.classList.remove('message-error');
        if ('value' in notifyField) notifyField.value = '';
        notifyField.innerHTML = '';
        notifyField.style.display = 'none';
    }

    const errorField = document.querySelector('#messagesAlert');
    const errorResponse = '#messagesAlertResponse';
    if (errorField) errorField.style.display = 'none';

    const params = new URLSearchParams({
        message_id: String(messageId),
        action: 'racketmanager_delete_message',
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
            handleAjaxError(response || { status: res.status, statusText: res.statusText }, errorResponse, errorField);
            if (errorField) errorField.style.display = '';
        } else {
            const data = response?.data || {};
            if (data.success !== false && messageRef) {
                messageRef.style.display = 'none';
            }
            if (notifyField) {
                notifyField.innerHTML = data.output ?? '';
                notifyField.style.display = '';
            }
        }
    } catch (err) {
        handleAjaxError(err, errorResponse, errorField);
        if (errorField) errorField.style.display = '';
    }
}

/**
 * Delete multiple messages via a form link/button
 * @param {Event} [event]
 * @param {HTMLAnchorElement|HTMLButtonElement} link - element inside a form
 */
export async function deleteMessages(event, link) {
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }
    if (confirm('Are you sure you want to delete these messages?') !== true) {
        return;
    }

    const formEl = link?.form;
    const params = new URLSearchParams();
    if (formEl) {
        const formData = new FormData(formEl);
        for (const [k, v] of formData.entries()) {
            params.append(k, v);
        }
    }
    params.set('action', 'racketmanager_delete_messages');
    if (!params.has('security')) {
        params.set('security', getAjaxNonce());
    }

    document.querySelectorAll('.selected').forEach((el) => el.classList.remove('selected'));

    const notifyField = document.querySelector('#message_detail');
    const errorField = document.querySelector('#messagesAlert');
    const errorResponse = '#messagesAlertResponse';

    if (errorField) errorField.style.display = 'none';
    if (notifyField) {
        notifyField.classList.remove('message-error');
        if ('value' in notifyField) notifyField.value = '';
        notifyField.innerHTML = '';
        notifyField.style.display = 'none';
    }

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
            handleAjaxError(response || { status: res.status, statusText: res.statusText }, errorResponse, errorField);
            if (errorField) errorField.style.display = '';
        } else {
            const data = response?.data || {};
            if (data.success !== false) {
                if (data.type) {
                    document.querySelectorAll(`.${data.type}`).forEach((el) => {
                        el.style.display = 'none';
                    });
                    const messageCountEl = document.querySelector(`#${data.type}-messages`);
                    if (messageCountEl) messageCountEl.textContent = '0';
                }
            }
            if (notifyField) {
                notifyField.innerHTML = data.output ?? '';
                notifyField.style.display = '';
            }
        }
    } catch (err) {
        handleAjaxError(err, errorResponse, errorField);
        if (errorField) errorField.style.display = '';
    }
}

let messagesInitialized = false;

function handleMessagesClick(e) {
    if (!e?.target || typeof e.target.closest !== 'function') return;

    const summary = e.target.closest('.message-summary');
    if (summary) {
        const messageId = summary.dataset.messageId || summary.getAttribute('data-message-id');
        return getMessage(e, messageId);
    }

    const delSingle = e.target.closest('#deleteMessage');
    if (delSingle) {
        const messageId = delSingle.dataset.msgId || delSingle.getAttribute('data-msg-id');
        return deleteMessage(e, messageId);
    }

    const delMulti = e.target.closest('#deleteMessages');
    if (delMulti) {
        return deleteMessages(e, delMulti);
    }
}

/**
 * Initialize the Messages feature and expose compatible globals.
 * This preserves backward compatibility with templates calling Racketmanager.getMessage()
 */
export function initializeMessages() {
    initializeAjaxError();

    if (!messagesInitialized) {
        document.addEventListener('click', handleMessagesClick);
        messagesInitialized = true;
    }
}
