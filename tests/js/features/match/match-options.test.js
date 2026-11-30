/**
 * @jest-environment jsdom
 */

import { initializeMatchOptions, openMatchOptions } from '../../../../src/js/features/match/match-options.js';
import * as ajaxErrorModule from '../../../../src/js/features/ajax/handle-ajax-error.js';
import * as modalUtils from '../../../../src/js/features/modals/modal-utils.js';

describe('features/match/match-options', () => {
    const originalFetch = global.fetch;

    beforeEach(() => {
        document.body.innerHTML = `
            <div id="loadingModal"></div>
            <div id="matchModal"></div>
            <div id="headerResponse" style="display:none;"></div>
            <div id="headerResponseResponse"></div>
        `;
        window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'nonce-123' };
        jest.clearAllMocks();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    describe('initializeMatchOptions', () => {
        test('reads matchId and matchOption from dataset when clicked', async () => {
            const fetchMock = jest.fn().mockResolvedValue({
                ok: true,
                text: async () => '<div>Modal Content</div>'
            });
            global.fetch = fetchMock;

            document.body.innerHTML += `
                <a href="#" class="matchOptionLink" data-match-id="456" data-match-option="schedule">Schedule</a>
            `;

            initializeMatchOptions();
            const link = document.querySelector('.matchOptionLink');
            link.click();

            // Wait a tick for async handler
            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(fetchMock).toHaveBeenCalledTimes(1);
            const [url, options] = fetchMock.mock.calls[0];
            expect(url).toBe('/wp-admin/admin-ajax.php');
            expect(options.body).toContain('match_id=456');
            expect(options.body).toContain('option=schedule');
            expect(options.body).toContain('action=racketmanager_match_option');
            expect(options.body).toContain('security=nonce-123');
        });

        test('reads matchId and matchOption from data- attributes', async () => {
            const fetchMock = jest.fn().mockResolvedValue({
                ok: true,
                text: async () => '<div>Modal Content</div>'
            });
            global.fetch = fetchMock;

            const link = document.createElement('a');
            link.className = 'matchOptionLink';
            link.setAttribute('data-match-id', '789');
            link.setAttribute('data-match-option', 'reset');
            document.body.appendChild(link);

            initializeMatchOptions();
            link.click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(fetchMock).toHaveBeenCalledTimes(1);
            const [, options] = fetchMock.mock.calls[0];
            expect(options.body).toContain('match_id=789');
            expect(options.body).toContain('option=reset');
        });

        test('does not initiate request if matchId or matchOption is missing', async () => {
            const fetchMock = jest.fn();
            global.fetch = fetchMock;

            const link = document.createElement('a');
            link.className = 'matchOptionLink';
            document.body.appendChild(link);

            initializeMatchOptions();
            link.click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(fetchMock).not.toHaveBeenCalled();
        });

        test('handles error status with valid JSON message', async () => {
            global.fetch = jest.fn().mockResolvedValue({
                ok: false,
                status: 400,
                statusText: 'Bad Request',
                text: async () => JSON.stringify({ message: 'Match is already locked' })
            });

            document.body.innerHTML += `
                <a href="#" class="matchOptionLink" data-match-id="100" data-match-option="schedule">Schedule</a>
            `;

            initializeMatchOptions();
            document.querySelector('.matchOptionLink').click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(document.getElementById('headerResponseResponse').innerHTML).toBe('Match is already locked');
            expect(document.getElementById('headerResponse').style.display).not.toBe('none');
        });

        test('handles error status with invalid JSON by delegating to handleAjaxError', async () => {
            const handleAjaxErrorSpy = jest.spyOn(ajaxErrorModule, 'handleAjaxError').mockImplementation(() => {});
            global.fetch = jest.fn().mockResolvedValue({
                ok: false,
                status: 500,
                statusText: 'Internal Server Error',
                text: async () => '<html>Not JSON</html>'
            });

            document.body.innerHTML += `
                <a href="#" class="matchOptionLink" data-match-id="100" data-match-option="schedule">Schedule</a>
            `;

            initializeMatchOptions();
            document.querySelector('.matchOptionLink').click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(handleAjaxErrorSpy).toHaveBeenCalledWith(
                expect.objectContaining({ status: 500, responseText: '<html>Not JSON</html>' }),
                '#headerResponseResponse',
                '#headerResponse'
            );
            expect(document.getElementById('headerResponse').style.display).not.toBe('none');
        });

        test('handles successful response by hiding loading modal, disposing previous modal, injecting content, dispatching content-loaded, and showing modal', async () => {
            const showModalSpy = jest.spyOn(modalUtils, 'showModal').mockImplementation(() => {});
            const hideModalAsyncSpy = jest.spyOn(modalUtils, 'hideModalAsync').mockResolvedValue();
            const disposeModalSpy = jest.spyOn(modalUtils, 'disposeModal').mockImplementation(() => {});

            const contentLoadedListener = jest.fn();
            document.addEventListener('rm:content-loaded', contentLoadedListener);

            global.fetch = jest.fn().mockResolvedValue({
                ok: true,
                text: async () => '<div id="content">Form content</div>'
            });

            document.body.innerHTML += `
                <a href="#" class="matchOptionLink" data-match-id="200" data-match-option="schedule">Schedule</a>
            `;

            initializeMatchOptions();
            document.querySelector('.matchOptionLink').click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(hideModalAsyncSpy).toHaveBeenCalledWith('#loadingModal');
            expect(disposeModalSpy).toHaveBeenCalledWith(document.getElementById('matchModal'));
            expect(document.getElementById('matchModal').innerHTML).toBe('<div id="content">Form content</div>');
            expect(contentLoadedListener).toHaveBeenCalledTimes(1);
            expect(contentLoadedListener.mock.calls[0][0].target).toBe(document.getElementById('matchModal'));
            expect(showModalSpy).toHaveBeenCalledWith(document.getElementById('matchModal'));

            document.removeEventListener('rm:content-loaded', contentLoadedListener);
        });

        test('ensures loading modal hide completes before content modal is shown during transition', async () => {
            let hideFinished = false;
            let showCalledAfterHide = false;

            jest.spyOn(modalUtils, 'showModal').mockImplementation((modal) => {
                if (modal === document.getElementById('matchModal')) {
                    showCalledAfterHide = hideFinished;
                }
            });

            jest.spyOn(modalUtils, 'hideModalAsync').mockImplementation(async () => {
                await new Promise((resolve) => setTimeout(resolve, 50));
                hideFinished = true;
            });

            global.fetch = jest.fn().mockResolvedValue({
                ok: true,
                text: async () => '<div>Content</div>'
            });

            document.body.innerHTML += `
                <a href="#" class="matchOptionLink" data-match-id="201" data-match-option="schedule">Schedule</a>
            `;

            initializeMatchOptions();
            document.querySelector('.matchOptionLink').click();

            await new Promise((resolve) => setTimeout(resolve, 80));

            expect(hideFinished).toBe(true);
            expect(showCalledAfterHide).toBe(true);
        });
    });
});
