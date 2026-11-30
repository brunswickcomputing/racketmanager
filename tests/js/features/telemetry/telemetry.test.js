jest.mock('../../../../src/js/config/app-config.js', () => ({
    telemetryEnabled: jest.fn(() => true),
    perfMarksEnabled: jest.fn(() => true),
}));
jest.mock('../../../../src/js/utils/logger.js', () => ({ recordEvent: jest.fn() }));

import { initializeTelemetry, fetchWithTelemetry } from '../../../../src/js/features/telemetry/index.js';
import { toggleFavourite } from '../../../../src/js/features/favourites/favourites.js';
import { perfMarksEnabled, telemetryEnabled } from '../../../../src/js/config/app-config.js';
import { recordEvent } from '../../../../src/js/utils/logger.js';

describe('native fetch telemetry', () => {
    let originalFetch;
    let originalJQuery;
    let originalMark;
    let originalMeasure;

    beforeEach(() => {
        originalFetch = global.fetch;
        originalJQuery = global.jQuery;
        originalMark = performance.mark;
        originalMeasure = performance.measure;
        delete global.jQuery;
        delete window.jQuery;
        performance.mark = jest.fn();
        performance.measure = jest.fn();
        global.fetch = jest.fn();
        telemetryEnabled.mockReturnValue(true);
        perfMarksEnabled.mockReturnValue(true);
        recordEvent.mockClear();
        window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'nonce' };
        document.body.innerHTML = '<button data-favourite="42" data-type="player" data-status="0"></button><div id="fav-msg-42"></div>';
        initializeTelemetry();
        initializeTelemetry();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        global.jQuery = originalJQuery;
        window.jQuery = originalJQuery;
        performance.mark = originalMark;
        performance.measure = originalMeasure;
        document.body.innerHTML = '';
    });

    test('a real favourite fetch emits one native send and complete pair', async () => {
        global.fetch.mockResolvedValue({ ok: true, json: async () => ({ success: true }) });
        await toggleFavourite(document.querySelector('[data-favourite]'));
        expect(recordEvent).toHaveBeenCalledTimes(2);
        expect(recordEvent).toHaveBeenNthCalledWith(1, 'ajax_send', { url: '/wp-admin/admin-ajax.php' });
        expect(recordEvent).toHaveBeenNthCalledWith(2, 'ajax_complete', { url: '/wp-admin/admin-ajax.php' });
        expect(performance.mark).toHaveBeenCalledWith('rm:ajax:start');
        expect(performance.measure).toHaveBeenCalledWith('rm:ajax:duration', 'rm:ajax:start', 'rm:ajax:end');
    });

    test('a rejected fetch still emits complete and propagates the rejection', async () => {
        global.fetch.mockRejectedValue(new Error('offline'));
        await expect(fetchWithTelemetry('/error', { method: 'POST' })).rejects.toThrow('offline');
        expect(recordEvent).toHaveBeenNthCalledWith(1, 'ajax_send', { url: '/error' });
        expect(recordEvent).toHaveBeenNthCalledWith(2, 'ajax_complete', { url: '/error' });
    });

    test('a synchronous fetch error still emits complete and rejects', async () => {
        global.fetch.mockImplementation(() => {
            throw new Error('sync failure');
        });
        await expect(fetchWithTelemetry('/sync-error', { method: 'POST' })).rejects.toThrow('sync failure');
        expect(recordEvent).toHaveBeenNthCalledWith(1, 'ajax_send', { url: '/sync-error' });
        expect(recordEvent).toHaveBeenNthCalledWith(2, 'ajax_complete', { url: '/sync-error' });
    });

    test('disabled telemetry does not dispatch events', async () => {
        telemetryEnabled.mockReturnValue(false);
        perfMarksEnabled.mockReturnValue(false);
        global.fetch.mockResolvedValue({ ok: true });
        await fetchWithTelemetry('/disabled');
        expect(recordEvent).not.toHaveBeenCalled();
    });

    test('perf marks record fetches when telemetry is disabled', async () => {
        telemetryEnabled.mockReturnValue(false);
        perfMarksEnabled.mockReturnValue(true);
        initializeTelemetry();
        global.fetch.mockResolvedValue({ ok: true });

        await fetchWithTelemetry('/perf-only');

        expect(global.fetch).toHaveBeenCalledWith('/perf-only', undefined);
        expect(performance.mark).toHaveBeenCalledWith('rm:ajax:start');
        expect(performance.mark).toHaveBeenCalledWith('rm:ajax:end');
        expect(performance.measure).toHaveBeenCalledWith('rm:ajax:duration', 'rm:ajax:start', 'rm:ajax:end');
        expect(recordEvent).toHaveBeenNthCalledWith(1, 'ajax_send', { url: '/perf-only' });
        expect(recordEvent).toHaveBeenNthCalledWith(2, 'ajax_complete', { url: '/perf-only' });
    });
});
