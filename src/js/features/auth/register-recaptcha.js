/**
 * Auth: Register reCAPTCHA (explicit render)
 * Renders invisible Google reCAPTCHA widget on .rm-recaptcha element.
 */

/**
 * Determine if a node is currently connected to the active document.
 *
 * @param {Element|null} node
 * @returns {boolean}
 */
function isNodeConnected(node) {
    if (!node) {
        return false;
    }
    if (typeof node.isConnected === 'boolean') {
        return node.isConnected;
    }
    return Boolean(node.ownerDocument?.contains(node));
}

/**
 * Submit the registration form.
 *
 * @param {Element} el
 */
function submitRegistrationForm(el) {
    const signupForm = (typeof document !== 'undefined' ? document.getElementById('signupForm') : null)
        || el.closest?.('form');
    if (signupForm && typeof signupForm.submit === 'function') {
        signupForm.submit();
    }
}

/**
 * Initialise explicit rendering for the registration reCAPTCHA widget.
 *
 * @param {Document|HTMLElement} [root=document] Root element to search for .rm-recaptcha
 * @param {object} [options={}] Polling and retry options for testing
 * @param {number} [options.pollInterval=50] Polling interval in ms
 * @param {number} [options.maxAttempts=100] Maximum poll attempts before timing out (5000ms default)
 * @returns {number|null} Widget ID if synchronously rendered, or timer ID if polling, or null
 */
export function initializeRegisterRecaptcha(root = document, options = {}) {
    if (!root || typeof root.querySelector !== 'function') {
        return null;
    }

    const el = (typeof root.matches === 'function' && root.matches('.rm-recaptcha[data-sitekey]'))
        ? root
        : root.querySelector('.rm-recaptcha[data-sitekey]');

    if (!el) {
        return null;
    }

    // Guard against rendering twice or duplicate initialisation while waiting
    if (el.dataset.recaptchaRendered === 'true' || el.dataset.recaptchaPending === 'true') {
        return null;
    }

    // Do not render if container is detached from the document
    if (!isNodeConnected(el)) {
        return null;
    }

    const pollInterval = options.pollInterval ?? 50;
    const maxAttempts = options.maxAttempts ?? 100;

    const renderWidget = () => {
        // Ensure container is still connected and not detached
        if (!isNodeConnected(el)) {
            delete el.dataset.recaptchaPending;
            return null;
        }

        if (el.dataset.recaptchaRendered === 'true') {
            delete el.dataset.recaptchaPending;
            return null;
        }

        const sitekey = el.dataset?.sitekey || el.dataset.sitekey;
        if (!sitekey) {
            delete el.dataset.recaptchaPending;
            return null;
        }

        const bindId = el.dataset?.bind || el.dataset.bind;
        if (bindId) {
            const button = (typeof document !== 'undefined' ? document.getElementById(bindId) : null)
                || root.querySelector?.(`#${bindId}`);
            if (!button || !isNodeConnected(button)) {
                delete el.dataset.recaptchaPending;
                return null;
            }
        }

        const renderParams = {
            sitekey,
            callback: () => {
                submitRegistrationForm(el);
            }
        };

        const size = el.dataset?.size || el.dataset.size;
        if (size) {
            renderParams.size = size;
        }

        const badge = el.dataset?.badge || el.dataset.badge;
        if (badge) {
            renderParams.badge = badge;
        }

        if (bindId) {
            renderParams.bind = bindId;
        }

        let widgetId = null;
        try {
            if (typeof window !== 'undefined' && window.grecaptcha && typeof window.grecaptcha.render === 'function') {
                widgetId = window.grecaptcha.render(el, renderParams);
            }
        } finally {
            delete el.dataset.recaptchaPending;
            el.dataset.recaptchaRendered = 'true';
            if (widgetId !== null && widgetId !== undefined) {
                el.dataset.recaptchaWidgetId = String(widgetId);
            }
        }

        return widgetId;
    };

    // If grecaptcha.render is immediately available, render synchronously
    if (typeof window !== 'undefined' && window.grecaptcha && typeof window.grecaptcha.render === 'function') {
        return renderWidget();
    }

    // Set pending state to prevent duplicate init during wait/polling
    el.dataset.recaptchaPending = 'true';

    let attempts = 0;
    let timerId = null;

    const teardown = () => {
        if (timerId !== null) {
            clearInterval(timerId);
            timerId = null;
        }
        delete el.dataset.recaptchaPending;
    };

    // If grecaptcha.ready is available, hook it while maintaining bounded poll/teardown
    if (typeof window !== 'undefined' && window.grecaptcha && typeof window.grecaptcha.ready === 'function') {
        window.grecaptcha.ready(() => {
            if (timerId !== null) {
                clearInterval(timerId);
                timerId = null;
            }
            if (typeof window.grecaptcha?.render === 'function') {
                renderWidget();
            } else {
                delete el.dataset.recaptchaPending;
            }
        });
    }

    timerId = setInterval(() => {
        attempts++;

        // Teardown if container was detached while waiting
        if (!isNodeConnected(el)) {
            teardown();
            return;
        }

        if (typeof window !== 'undefined' && window.grecaptcha && typeof window.grecaptcha.render === 'function') {
            if (timerId !== null) {
                clearInterval(timerId);
                timerId = null;
            }
            renderWidget();
            return;
        }

        if (attempts >= maxAttempts) {
            // Timed out: clear interval and remove pending so retry is possible
            teardown();
        }
    }, pollInterval);

    return timerId;
}
