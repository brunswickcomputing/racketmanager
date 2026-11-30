/**
 * @jest-environment jsdom
 */

import { initializeRubberStatusModal, openRubberStatusModal, setRubberStatus } from '../../../../src/js/features/match/rubber-status-modal.js';
import * as modalUtils from '../../../../src/js/features/modals/modal-utils.js';

describe('features/match/rubber-status-modal', () => {
    const originalFetch = global.fetch;

    beforeEach(() => {
        document.body.innerHTML = `
            <div id="loadingModal"></div>
            <div id="scoreStatusModal"></div>
            <div id="matchAlert" style="display:none;"></div>
            <div id="matchAlertResponse"></div>
            <div id="scoreStatusResponse" style="display:none;"></div>
            <div id="scoreStatusResponseText"></div>
            <div id="splashBlockRubber"></div>
            <input id="match_status_2" value="completed" />
        `;
        window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'nonce-rm' };
        jest.clearAllMocks();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    describe('initializeRubberStatusModal', () => {
        test('reads rubberId and rubberNumber from trigger.dataset when clicked', async () => {
            const fetchMock = jest.fn().mockResolvedValue({
                ok: true,
                text: async () => '<div>Modal Content</div>'
            });
            global.fetch = fetchMock;

            document.body.innerHTML += `
                <button type="button" data-action="open-rubber-status-modal" data-rubber-id="101" data-rubber-number="2">Open</button>
            `;

            initializeRubberStatusModal();
            const btn = document.querySelector('[data-action="open-rubber-status-modal"]');
            btn.click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(fetchMock).toHaveBeenCalledTimes(1);
            const [url, options] = fetchMock.mock.calls[0];
            expect(url).toBe('/wp-admin/admin-ajax.php');
            expect(options.body).toContain('rubber_id=101');
            expect(options.body).toContain('score_status=completed');
            expect(options.body).toContain('modal=scoreStatusModal');
            expect(options.body).toContain('action=racketmanager_match_rubber_status');
            expect(options.body).toContain('security=nonce-rm');
        });

        test('handles trigger when dataset properties are absent', async () => {
            const fetchMock = jest.fn().mockResolvedValue({
                ok: true,
                text: async () => '<div>Modal Content</div>'
            });
            global.fetch = fetchMock;

            const btn = document.createElement('button');
            btn.setAttribute('data-action', 'open-rubber-status-modal');
            document.body.appendChild(btn);

            initializeRubberStatusModal();
            btn.click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(fetchMock).toHaveBeenCalledTimes(1);
            const [, options] = fetchMock.mock.calls[0];
            expect(options.body).toContain('modal=scoreStatusModal');
        });

        test('handles error status with valid JSON message', async () => {
            global.fetch = jest.fn().mockResolvedValue({
                ok: false,
                status: 400,
                statusText: 'Bad Request',
                text: async () => JSON.stringify({ message: 'Rubber status locked' })
            });

            document.body.innerHTML += `
                <button type="button" data-action="open-rubber-status-modal" data-rubber-id="101" data-rubber-number="2">Open</button>
            `;

            initializeRubberStatusModal();
            document.querySelector('[data-action="open-rubber-status-modal"]').click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(document.getElementById('matchAlertResponse').innerHTML).toBe('Rubber status locked');
            expect(document.getElementById('matchAlert').style.display).not.toBe('none');
        });

        test('handles error status with invalid JSON by falling back to default message', async () => {
            global.fetch = jest.fn().mockResolvedValue({
                ok: false,
                status: 500,
                statusText: 'Internal Server Error',
                text: async () => '<html>Server Error</html>'
            });

            document.body.innerHTML += `
                <button type="button" data-action="open-rubber-status-modal" data-rubber-id="101" data-rubber-number="2">Open</button>
            `;

            initializeRubberStatusModal();
            document.querySelector('[data-action="open-rubber-status-modal"]').click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(document.getElementById('matchAlertResponse').innerHTML).toBe('An error occurred');
            expect(document.getElementById('matchAlert').style.display).not.toBe('none');
        });

        test('handles successful open by hiding loading modal, disposing previous modal, injecting content, dispatching content-loaded, and showing modal', async () => {
            const showModalSpy = jest.spyOn(modalUtils, 'showModal').mockImplementation(() => {});
            const hideModalAsyncSpy = jest.spyOn(modalUtils, 'hideModalAsync').mockResolvedValue();
            const disposeModalSpy = jest.spyOn(modalUtils, 'disposeModal').mockImplementation(() => {});

            const contentLoadedListener = jest.fn();
            document.addEventListener('rm:content-loaded', contentLoadedListener);

            global.fetch = jest.fn().mockResolvedValue({
                ok: true,
                text: async () => '<div id="rubber-form">Rubber Status Form</div>'
            });

            document.body.innerHTML += `
                <button type="button" data-action="open-rubber-status-modal" data-rubber-id="101" data-rubber-number="2">Open</button>
            `;

            initializeRubberStatusModal();
            document.querySelector('[data-action="open-rubber-status-modal"]').click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(hideModalAsyncSpy).toHaveBeenCalledWith('#loadingModal');
            expect(disposeModalSpy).toHaveBeenCalledWith(document.getElementById('scoreStatusModal'));
            expect(document.getElementById('scoreStatusModal').innerHTML).toBe('<div id="rubber-form">Rubber Status Form</div>');
            expect(contentLoadedListener).toHaveBeenCalledTimes(1);
            expect(contentLoadedListener.mock.calls[0][0].target).toBe(document.getElementById('scoreStatusModal'));
            expect(showModalSpy).toHaveBeenCalledWith(document.getElementById('scoreStatusModal'));

            document.removeEventListener('rm:content-loaded', contentLoadedListener);
        });

        test('ensures loading modal hide completes before score status modal is shown during transition', async () => {
            let hideFinished = false;
            let showCalledAfterHide = false;

            jest.spyOn(modalUtils, 'showModal').mockImplementation((modal) => {
                if (modal === document.getElementById('scoreStatusModal')) {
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
                <button type="button" data-action="open-rubber-status-modal" data-rubber-id="102" data-rubber-number="3">Open</button>
            `;

            initializeRubberStatusModal();
            document.querySelector('[data-action="open-rubber-status-modal"]').click();

            await new Promise((resolve) => setTimeout(resolve, 80));

            expect(hideFinished).toBe(true);
            expect(showCalledAfterHide).toBe(true);
        });

        test('handles setRubberStatus saving status and updating UI', async () => {
            const hideModalSpy = jest.spyOn(modalUtils, 'hideModal').mockImplementation(() => {});
            global.fetch = jest.fn().mockResolvedValue({
                ok: true,
                json: async () => ({
                    success: true,
                    data: {
                        rubber_number: 2,
                        score_status: 'walkover',
                        modal: 'scoreStatusModal',
                        status_message: { 1: 'Home walkover', 2: 'Away conceded' },
                        status_class: { 1: 'winner', 2: 'loser' }
                    }
                })
            });

            document.body.innerHTML += `
                <form id="rubberStatusForm">
                    <input type="hidden" name="rubber_id" value="101" />
                    <button type="button" data-action="set-rubber-status">Save</button>
                </form>
                <div id="match-message-2-1"></div>
                <div id="match-message-2-2"></div>
                <div id="match-status-2-1"></div>
                <div id="match-status-2-2"></div>
            `;

            initializeRubberStatusModal();
            const saveBtn = document.querySelector('[data-action="set-rubber-status"]');
            saveBtn.click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(global.fetch).toHaveBeenCalledTimes(1);
            const [, options] = global.fetch.mock.calls[0];
            expect(options.body).toContain('action=racketmanager_set_rubber_status');
            expect(options.body).toContain('rubber_id=101');

            expect(document.getElementById('match_status_2').value).toBe('walkover');
            expect(document.getElementById('match-status-2-1').classList.contains('winner')).toBe(true);
            expect(document.getElementById('match-status-2-2').classList.contains('loser')).toBe(true);
            expect(hideModalSpy).toHaveBeenCalledWith('#scoreStatusModal');
        });
    });
});
