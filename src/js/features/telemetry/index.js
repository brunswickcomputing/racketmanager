import { perfMarksEnabled, telemetryEnabled } from '../../config/app-config.js';
import { recordEvent } from '../../utils/logger.js';

/**
 * Initialise lightweight telemetry.
 * - Adds optional AJAX performance marks and basic event recording.
 * - No network transmission by default; logs stay local via logger.
 */
function onSend(url) {
    if (perfMarksEnabled()) {
        try {
            performance.mark('rm:ajax:start');
        } catch (e) {
            console.error(e);
        }
    }
    recordEvent('ajax_send', { url });
}

function onComplete(url) {
    if (perfMarksEnabled()) {
        try {
            performance.mark('rm:ajax:end');
            performance.measure('rm:ajax:duration', 'rm:ajax:start', 'rm:ajax:end');
        } catch (e) {
            console.error(e);
        }
    }
    recordEvent('ajax_complete', { url });
}

function handleAjaxSend(e) {
    onSend(e?.detail?.url);
}

function handleAjaxComplete(e) {
    onComplete(e?.detail?.url);
}

/**
 * Dispatch a native AJAX send telemetry event.
 *
 * @param {string} [url]
 */
export function recordAjaxSend(url) {
    if (typeof document === 'undefined') {return;}
    try {
        document.dispatchEvent(new CustomEvent('rm:ajax:send', { detail: { url } }));
    } catch (_) { /* best-effort: ignore */ }
}

/**
 * Dispatch a native AJAX complete telemetry event.
 *
 * @param {string} [url]
 */
export function recordAjaxComplete(url) {
    if (typeof document === 'undefined') {return;}
    try {
        document.dispatchEvent(new CustomEvent('rm:ajax:complete', { detail: { url } }));
    } catch (_) { /* best-effort: ignore */ }
}

async function runWithTelemetry(url, options) {
    recordAjaxSend(url);
    try {
        return await fetch(url, options);
    } finally {
        recordAjaxComplete(url);
    }
}

/**
 * Fetch with opt-in native request timing events for callers that use this wrapper.
 * Keep the native fetch response unchanged.
 *
 * @param {string} url
 * @param {RequestInit} options
 * @returns {Promise<Response>}
 */
export function fetchWithTelemetry(url, options) {
    if (!telemetryEnabled() && !perfMarksEnabled()) {return fetch(url, options);}
    return runWithTelemetry(url, options);
}

/**
 * Initialise lightweight telemetry.
 * - Adds optional AJAX performance marks and basic event recording.
 * - No network transmission by default; logs stay local via logger.
 */
export function initializeTelemetry() {
    if (!telemetryEnabled() && !perfMarksEnabled()) {return;}
    if (typeof document === 'undefined') {return;}

    document.removeEventListener('rm:ajax:send', handleAjaxSend);
    document.addEventListener('rm:ajax:send', handleAjaxSend);

    document.removeEventListener('rm:ajax:complete', handleAjaxComplete);
    document.addEventListener('rm:ajax:complete', handleAjaxComplete);
}
