/**
 * @jest-environment jsdom
 */

import { printScoreCard } from '../../../../src/js/features/printing/print-scorecard.js';

class MockResponse {
    constructor(body = '', init = {}) {
        this.status = init.status || 200;
        this.statusText = init.statusText || (this.status >= 200 && this.status < 300 ? 'OK' : 'Error');
        this.ok = this.status >= 200 && this.status < 300;
        this._body = typeof body === 'object' && body !== null ? JSON.stringify(body) : String(body);
        this.bodyUsed = false;
    }
    async text() {
        if (this.bodyUsed) throw new TypeError('Body is unusable: Body has already been read');
        this.bodyUsed = true;
        return this._body;
    }
    async json() {
        if (this.bodyUsed) throw new TypeError('Body is unusable: Body has already been read');
        this.bodyUsed = true;
        return JSON.parse(this._body);
    }
}

describe('features/printing/print-scorecard', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'nonce-print-test'
        };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
        delete window.Racketmanager;
    });

    test('opens popup window and writes content on success', async () => {
        document.body.innerHTML = `
            <div id="feedback-50"></div>
        `;

        const mockWindow = {
            document: {
                head: { innerHTML: '' },
                body: { innerHTML: '' }
            }
        };
        const spyOpen = jest.spyOn(globalThis, 'open').mockReturnValue(mockWindow);
        global.fetch.mockResolvedValueOnce(new MockResponse('<div>Scorecard Content</div>', {
            status: 200,
            headers: { 'Content-Type': 'text/html; charset=UTF-8' }
        }));

        const fakeEvt = { preventDefault: jest.fn() };
        await printScoreCard(fakeEvt, 50);

        expect(fakeEvt.preventDefault).toHaveBeenCalled();
        expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body: expect.any(String),
        }));

        const bodyStr = global.fetch.mock.calls[0][1].body;
        expect(bodyStr).toContain('action=racketmanager_match_card');
        expect(bodyStr).toContain('matchId=50');
        expect(bodyStr).toContain('security=nonce-print-test');

        expect(spyOpen).toHaveBeenCalledWith('about:blank', 'match_card', 'popup, width=800,height=775');
        expect(mockWindow.document.body.innerHTML).toContain('Scorecard Content');

        spyOpen.mockRestore();
    });

    test('displays popup blocker error when window.open returns null', async () => {
        document.body.innerHTML = `
            <div id="feedback-50"></div>
        `;

        const spyOpen = jest.spyOn(globalThis, 'open').mockReturnValue(null);
        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({ data: '<div>Scorecard Content</div>' })
        });

        await printScoreCard(null, 50);

        expect(document.getElementById('feedback-50').textContent).toContain('turn off pop blocker');
        expect(document.getElementById('feedback-50').className).toContain('message-error');

        spyOpen.mockRestore();
    });

    test('displays error message from PHP error response with data.msg', async () => {
        document.body.innerHTML = `
            <div id="feedback-50"></div>
        `;

        global.fetch.mockResolvedValueOnce(new MockResponse(JSON.stringify({
            success: false,
            data: { msg: 'Match id not supplied' }
        }), {
            status: 400,
            headers: { 'Content-Type': 'application/json' }
        }));

        await printScoreCard(null, 50);

        expect(document.getElementById('feedback-50').textContent).toBe('Match id not supplied');
        expect(document.getElementById('feedback-50').className).toContain('message-error');
    });

    test('displays error message on AJAX failure', async () => {
        document.body.innerHTML = `
            <div id="feedback-50"></div>
        `;

        global.fetch.mockResolvedValueOnce({
            ok: false,
            statusText: 'Bad Request',
            json: async () => ({ data: 'Scorecard not generated' })
        });

        await printScoreCard(null, 50);

        expect(document.getElementById('feedback-50').textContent).toBe('Scorecard not generated');
        expect(document.getElementById('feedback-50').className).toContain('message-error');
    });

    test('falls back to statusText on AJAX failure when responseJSON is absent', async () => {
        document.body.innerHTML = `
            <div id="feedback-50"></div>
        `;

        global.fetch.mockResolvedValueOnce({
            ok: false,
            statusText: 'Not Found',
            json: async () => null
        });

        await printScoreCard(null, 50);

        expect(document.getElementById('feedback-50').textContent).toBe('Not Found');
        expect(document.getElementById('feedback-50').className).toContain('message-error');
    });

    test('falls back to default error message on AJAX failure when both responseJSON and statusText are absent', async () => {
        document.body.innerHTML = `
            <div id="feedback-50"></div>
        `;

        global.fetch.mockResolvedValueOnce({
            ok: false,
            statusText: '',
            json: async () => null
        });

        await printScoreCard(null, 50);

        expect(document.getElementById('feedback-50').textContent).toBe('Request failed');
        expect(document.getElementById('feedback-50').className).toContain('message-error');
    });

    test('defensively ignores restricted stylesheet property access when building head', async () => {
        document.body.innerHTML = `
            <div id="feedback-50"></div>
        `;

        const mockWindow = {
            document: {
                head: { innerHTML: '' },
                body: { innerHTML: '' }
            }
        };
        const spyOpen = jest.spyOn(globalThis, 'open').mockReturnValue(mockWindow);
        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({ data: '<div>Scorecard Content</div>' })
        });

        const originalStyleSheets = Object.getOwnPropertyDescriptor(document, 'styleSheets');
        const restrictedSheet = {};
        Object.defineProperty(restrictedSheet, 'href', {
            get: () => {
                throw new DOMException('Inaccessible stylesheet property', 'SecurityError');
            }
        });
        const normalSheet = { href: 'https://example.com/style.css' };

        Object.defineProperty(document, 'styleSheets', {
            value: [restrictedSheet, normalSheet],
            configurable: true
        });

        try {
            await expect(printScoreCard(null, 50)).resolves.not.toThrow();
            expect(mockWindow.document.head.innerHTML).toContain('https://example.com/style.css');
            expect(mockWindow.document.body.innerHTML).toContain('Scorecard Content');
        } finally {
            if (originalStyleSheets) {
                Object.defineProperty(document, 'styleSheets', originalStyleSheets);
            } else {
                delete document.styleSheets;
            }
            spyOpen.mockRestore();
        }
    });

    test('falls back to documentElement.innerHTML when setting head innerHTML throws', async () => {
        document.body.innerHTML = `
            <div id="feedback-50"></div>
        `;

        const mockWindow = {
            document: {
                head: {
                    set innerHTML(_) {
                        throw new Error('Disallowed innerHTML');
                    }
                },
                body: { innerHTML: '' },
                documentElement: { innerHTML: '' }
            }
        };
        const spyOpen = jest.spyOn(globalThis, 'open').mockReturnValue(mockWindow);
        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({ data: '<div>Fallback Content</div>' })
        });

        await printScoreCard(null, 50);

        expect(mockWindow.document.documentElement.innerHTML).toContain('Fallback Content');

        spyOpen.mockRestore();
    });

    test('falls back to body.innerHTML when documentElement is missing and head innerHTML throws', async () => {
        document.body.innerHTML = `
            <div id="feedback-50"></div>
        `;

        const mockWindow = {
            document: {
                head: {
                    set innerHTML(_) {
                        throw new Error('Disallowed innerHTML');
                    }
                },
                body: { innerHTML: '' }
            }
        };
        const spyOpen = jest.spyOn(globalThis, 'open').mockReturnValue(mockWindow);
        global.fetch.mockResolvedValueOnce({
            ok: true,
            json: async () => ({ data: '<div>Fallback Body Content</div>' })
        });

        await printScoreCard(null, 50);

        expect(mockWindow.document.body.innerHTML).toContain('Fallback Body Content');

        spyOpen.mockRestore();
    });
});
