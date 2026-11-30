/**
 * @jest-environment jsdom
 */

import { executePlayerSearch, initializePlayerSearch } from '../../../../src/js/features/player/player-search.js';
import * as ajaxErrorModule from '../../../../src/js/features/ajax/handle-ajax-error.js';

describe('features/player/player-search', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = `
            <form id="playerSearch">
                <input type="text" id="search_string" value="" />
            </form>
            <div id="playerSearchContent"></div>
            <div id="searchResultsContainer" style="display: none;"></div>
            <div id="pageContentTab"><div>Initial Tab HTML</div></div>
            <div id="headerResponse" style="display: none;">
                <span id="headerResponseText"></span>
            </div>
        `;
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'search-nonce-123'
        };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        delete window.ajax_var;
        jest.restoreAllMocks();
    });

    test('does nothing when search string is empty', async () => {
        const event = { preventDefault: jest.fn() };
        await executePlayerSearch(event);

        expect(event.preventDefault).toHaveBeenCalled();
        expect(global.fetch).not.toHaveBeenCalled();
    });

    test('executes fetch, shows results, and pushes state to history on success', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: true,
            text: async () => '<div>Results</div>'
        });

        const pushStateSpy = jest.spyOn(globalThis.history, 'pushState').mockImplementation(() => {});

        document.getElementById('search_string').value = 'Federer';
        await executePlayerSearch();

        expect(global.fetch).toHaveBeenCalledWith(
            expect.stringContaining('search_string=Federer'),
            expect.objectContaining({
                method: 'GET',
            })
        );

        expect(document.getElementById('playerSearchContent').classList.contains('is-loading')).toBe(false);
        expect(document.getElementById('searchResultsContainer').style.display).not.toBe('none');
        expect(document.getElementById('searchResultsContainer').innerHTML).toBe('<div>Results</div>');
        expect(pushStateSpy).toHaveBeenCalledWith(
            expect.stringContaining('Initial Tab HTML'),
            '',
            expect.stringContaining('q=Federer')
        );
    });

    test('suppresses error when history.pushState throws an exception on success', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: true,
            text: async () => '<div>Results</div>'
        });

        jest.spyOn(globalThis.history, 'pushState').mockImplementation(() => {
            throw new DOMException('QuotaExceededError', 'QuotaExceededError');
        });

        document.getElementById('search_string').value = 'Nadal';

        await expect(executePlayerSearch()).resolves.not.toThrow();

        expect(document.getElementById('searchResultsContainer').style.display).not.toBe('none');
        expect(document.getElementById('playerSearchContent').classList.contains('is-loading')).toBe(false);
    });

    test('falls back to location.pathname when URL parsing throws in pushQueryToHistory', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: true,
            text: async () => '<div>Results</div>'
        });

        jest.spyOn(globalThis, 'URL').mockImplementation(() => {
            throw new TypeError('Invalid URL');
        });

        const pushStateSpy = jest.spyOn(globalThis.history, 'pushState').mockImplementation(() => {});

        document.getElementById('search_string').value = 'Alcaraz';
        await executePlayerSearch();

        expect(pushStateSpy).toHaveBeenCalledWith(
            expect.any(String),
            '',
            expect.stringContaining(`${globalThis.location.pathname}?q=Alcaraz`)
        );
    });

    test('handles AJAX error by calling handleAjaxError and showing error container', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: false,
            status: 500,
            statusText: 'Server Error'
        });

        const handleAjaxErrorSpy = jest.spyOn(ajaxErrorModule, 'handleAjaxError').mockImplementation(() => {});

        document.getElementById('search_string').value = 'Djokovic';
        await executePlayerSearch();

        expect(document.getElementById('playerSearchContent').classList.contains('is-loading')).toBe(false);
        expect(handleAjaxErrorSpy).toHaveBeenCalledWith(
            expect.objectContaining({ status: 500, statusText: 'Server Error' }),
            '#headerResponseText',
            '#headerResponse'
        );
        expect(document.getElementById('headerResponse').style.display).not.toBe('none');
    });

    test('initializePlayerSearch binds form submit to executePlayerSearch', async () => {
        global.fetch.mockResolvedValueOnce({
            ok: true,
            text: async () => '<div>Results</div>'
        });

        initializePlayerSearch();

        document.getElementById('search_string').value = 'Murray';
        const form = document.getElementById('playerSearch');
        const submitEvent = new Event('submit', { bubbles: true, cancelable: true });
        form.dispatchEvent(submitEvent);

        expect(global.fetch).toHaveBeenCalled();
    });
});
