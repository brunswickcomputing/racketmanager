/**
 * @jest-environment jsdom
 */

import { initializeRegisterRecaptcha } from '../../../../src/js/features/auth/register-recaptcha.js';

describe('features/auth/register-recaptcha', () => {
    let originalGrecaptcha;

    beforeEach(() => {
        jest.useFakeTimers();
        originalGrecaptcha = window.grecaptcha;
        delete window.grecaptcha;

        document.body.innerHTML = `
            <form id="signupForm" method="post" action="/register">
                <div class="recaptcha-container">
                    <div class="rm-recaptcha"
                         data-sitekey="test-sitekey-123"
                         data-size="invisible"
                         data-badge="inline"
                         data-bind="recaptchaSubmit"></div>
                </div>
                <button type="submit" id="recaptchaSubmit">Register</button>
            </form>
        `;
    });

    afterEach(() => {
        jest.clearAllTimers();
        jest.useRealTimers();
        if (originalGrecaptcha !== undefined) {
            window.grecaptcha = originalGrecaptcha;
        } else {
            delete window.grecaptcha;
        }
        document.body.innerHTML = '';
    });

    test('renders reCAPTCHA widget immediately when window.grecaptcha.render is available', () => {
        const renderMock = jest.fn().mockReturnValue(0);
        window.grecaptcha = { render: renderMock };

        const widgetId = initializeRegisterRecaptcha(document);

        expect(widgetId).toBe(0);
        expect(renderMock).toHaveBeenCalledTimes(1);

        const el = document.querySelector('.rm-recaptcha');
        expect(renderMock).toHaveBeenCalledWith(el, expect.objectContaining({
            sitekey: 'test-sitekey-123',
            size: 'invisible',
            badge: 'inline',
            bind: 'recaptchaSubmit',
            callback: expect.any(Function)
        }));

        expect(el.getAttribute('data-recaptcha-rendered')).toBe('true');
        expect(el.getAttribute('data-recaptcha-widget-id')).toBe('0');
        expect(el.hasAttribute('data-recaptcha-pending')).toBe(false);
    });

    test('reCAPTCHA callback submits #signupForm', () => {
        let callbackCaptured = null;
        window.grecaptcha = {
            render: jest.fn((el, params) => {
                callbackCaptured = params.callback;
                return 42;
            })
        };

        const form = document.getElementById('signupForm');
        form.submit = jest.fn();

        initializeRegisterRecaptcha(document);

        expect(typeof callbackCaptured).toBe('function');
        callbackCaptured();

        expect(form.submit).toHaveBeenCalledTimes(1);
    });

    test('reCAPTCHA callback falls back to el.closest("form") if signupForm ID is not found', () => {
        let callbackCaptured = null;
        window.grecaptcha = {
            render: jest.fn((el, params) => {
                callbackCaptured = params.callback;
                return 1;
            })
        };

        const form = document.getElementById('signupForm');
        form.removeAttribute('id');
        form.submit = jest.fn();

        initializeRegisterRecaptcha(document);

        callbackCaptured();
        expect(form.submit).toHaveBeenCalledTimes(1);
    });

    test('guards against rendering twice on subsequent calls', () => {
        const renderMock = jest.fn().mockReturnValue(0);
        window.grecaptcha = { render: renderMock };

        initializeRegisterRecaptcha(document);
        expect(renderMock).toHaveBeenCalledTimes(1);

        const secondResult = initializeRegisterRecaptcha(document);
        expect(secondResult).toBeNull();
        expect(renderMock).toHaveBeenCalledTimes(1);
    });

    test('does nothing when .rm-recaptcha is not present in root', () => {
        document.body.innerHTML = '<div>No captcha here</div>';
        const renderMock = jest.fn();
        window.grecaptcha = { render: renderMock };

        const result = initializeRegisterRecaptcha(document);
        expect(result).toBeNull();
        expect(renderMock).not.toHaveBeenCalled();
    });

    test('does nothing when root is null or invalid', () => {
        window.grecaptcha = { render: jest.fn() };
        expect(initializeRegisterRecaptcha(null)).toBeNull();
        expect(initializeRegisterRecaptcha({})).toBeNull();
        expect(window.grecaptcha.render).not.toHaveBeenCalled();
    });

    test('does not render when container is detached from document', () => {
        const detachedContainer = document.createElement('div');
        detachedContainer.innerHTML = `
            <div class="rm-recaptcha" data-sitekey="test-key" data-bind="btn1"></div>
            <button id="btn1">Submit</button>
        `;

        window.grecaptcha = { render: jest.fn() };

        const result = initializeRegisterRecaptcha(detachedContainer);
        expect(result).toBeNull();
        expect(window.grecaptcha.render).not.toHaveBeenCalled();
    });

    test('does not render when bind button is missing or detached', () => {
        const btn = document.getElementById('recaptchaSubmit');
        btn.remove();

        window.grecaptcha = { render: jest.fn() };

        const result = initializeRegisterRecaptcha(document);
        expect(result).toBeNull();
        expect(window.grecaptcha.render).not.toHaveBeenCalled();
    });

    test('waits for late-loading grecaptcha via bounded polling and renders when available', () => {
        const renderMock = jest.fn().mockReturnValue(7);

        // Initially grecaptcha is undefined
        const timerId = initializeRegisterRecaptcha(document, { pollInterval: 20, maxAttempts: 10 });
        expect(timerId).not.toBeNull();

        const el = document.querySelector('.rm-recaptcha');
        expect(el.getAttribute('data-recaptcha-pending')).toBe('true');
        expect(el.getAttribute('data-recaptcha-rendered')).toBeNull();

        // Duplicate call while pending is ignored
        const duplicateResult = initializeRegisterRecaptcha(document);
        expect(duplicateResult).toBeNull();

        // Advance 1 tick: still not available
        jest.advanceTimersByTime(20);
        expect(renderMock).not.toHaveBeenCalled();

        // grecaptcha script finishes loading
        window.grecaptcha = { render: renderMock };

        // Advance next tick
        jest.advanceTimersByTime(20);

        expect(renderMock).toHaveBeenCalledTimes(1);
        expect(el.getAttribute('data-recaptcha-rendered')).toBe('true');
        expect(el.getAttribute('data-recaptcha-widget-id')).toBe('7');
        expect(el.hasAttribute('data-recaptcha-pending')).toBe(false);
    });

    test('uses grecaptcha.ready when present', () => {
        const renderMock = jest.fn().mockReturnValue(9);
        let readyCallback = null;

        window.grecaptcha = {
            ready: jest.fn(cb => {
                readyCallback = cb;
            })
        };

        initializeRegisterRecaptcha(document);
        expect(window.grecaptcha.ready).toHaveBeenCalledTimes(1);

        // Now simulate render becoming available when ready callback fires
        window.grecaptcha.render = renderMock;
        readyCallback();

        expect(renderMock).toHaveBeenCalledTimes(1);
        const el = document.querySelector('.rm-recaptcha');
        expect(el.getAttribute('data-recaptcha-rendered')).toBe('true');
        expect(el.getAttribute('data-recaptcha-widget-id')).toBe('9');
    });

    test('tears down polling and does not render if container is removed while waiting', () => {
        const renderMock = jest.fn();
        initializeRegisterRecaptcha(document, { pollInterval: 20, maxAttempts: 10 });

        const el = document.querySelector('.rm-recaptcha');
        expect(el.getAttribute('data-recaptcha-pending')).toBe('true');

        // Remove container from DOM
        el.parentElement.remove();

        // grecaptcha loads
        window.grecaptcha = { render: renderMock };

        // Advance timer
        jest.advanceTimersByTime(20);

        expect(renderMock).not.toHaveBeenCalled();
        expect(el.hasAttribute('data-recaptcha-pending')).toBe(false);
    });

    test('stops polling on timeout and allows subsequent retry', () => {
        const renderMock = jest.fn().mockReturnValue(3);

        initializeRegisterRecaptcha(document, { pollInterval: 10, maxAttempts: 3 });

        const el = document.querySelector('.rm-recaptcha');
        expect(el.getAttribute('data-recaptcha-pending')).toBe('true');

        // Advance past maxAttempts (30ms)
        jest.advanceTimersByTime(40);

        // Pending flag cleared on timeout
        expect(el.hasAttribute('data-recaptcha-pending')).toBe(false);
        expect(el.hasAttribute('data-recaptcha-rendered')).toBe(false);

        // Later grecaptcha loads
        window.grecaptcha = { render: renderMock };

        // Retrying succeeds
        initializeRegisterRecaptcha(document);
        expect(renderMock).toHaveBeenCalledTimes(1);
        expect(el.getAttribute('data-recaptcha-rendered')).toBe('true');
    });
});
