/**
 * @jest-environment jsdom
 */

import { initializeMatchStatusModal, openMatchStatusModal } from '../../../../src/js/features/modals/match-status-modal.js';

describe('features/modals/match-status-modal', () => {
    let callLog;
    let modalInstance;

    beforeEach(() => {
        document.body.innerHTML = `
            <div id="scoreStatusModal"></div>
            <div id="headerResponse" style="display:none;"></div>
            <div id="headerResponseResponse"></div>
            <input id="match_status" value="in_progress" />
            <div id="loadingModal"></div>
        `;
        window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'nonce-123' };
        callLog = [];
        jest.clearAllMocks();

        modalInstance = {
            show: jest.fn(function() {
                callLog.push('show:' + this.element?.id);
                if (this.element) {
                    this.element.classList.add('show');
                    this.element.dispatchEvent(new Event('shown.bs.modal'));
                }
            }),
            hide: jest.fn(function() {
                callLog.push('hide:' + this.element?.id);
                if (this.element) {
                    this.element.classList.remove('show');
                    this.element.dispatchEvent(new Event('hidden.bs.modal'));
                }
            }),
            dispose: jest.fn(function() {
                callLog.push('dispose:' + this.element?.id);
            }),
        };

        const ModalMock = jest.fn((el) => {
            const inst = { ...modalInstance, element: el };
            return inst;
        });
        ModalMock.getInstance = jest.fn((el) => {
            return { ...modalInstance, element: el };
        });
        ModalMock.getOrCreateInstance = jest.fn((el) => {
            return { ...modalInstance, element: el };
        });

        global.bootstrap = {
            Modal: ModalMock,
        };
    });

    afterEach(() => {
        delete global.bootstrap;
        delete global.fetch;
        document.body.innerHTML = '';
        jest.restoreAllMocks();
    });

    describe('initializeMatchStatusModal & openMatchStatusModal', () => {
        test('reads matchId from dataset.matchId when clicked, hides loading modal BEFORE showing content modal', async () => {
            document.body.innerHTML += `
                <button type="button" data-action="open-match-status-modal" data-match-id="555">Status</button>
            `;

            global.fetch = jest.fn().mockResolvedValue({
                ok: true,
                text: jest.fn().mockResolvedValue('<div id="modalBody">Status options</div>'),
            });

            initializeMatchStatusModal();
            const btn = document.querySelector('[data-action="open-match-status-modal"]');
            btn.click();

            expect(global.fetch).toHaveBeenCalledWith(
                '/wp-admin/admin-ajax.php',
                expect.objectContaining({
                    method: 'POST',
                    body: expect.stringContaining('match_id=555'),
                })
            );

            // Wait for all microtasks to settle
            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(document.getElementById('scoreStatusModal').innerHTML).toBe('<div id="modalBody">Status options</div>');

            // Verify order: loadingModal show -> loadingModal hide -> scoreStatusModal show
            const hideLoadingIndex = callLog.indexOf('hide:loadingModal');
            const showScoreIndex = callLog.indexOf('show:scoreStatusModal');

            expect(hideLoadingIndex).toBeGreaterThan(-1);
            expect(showScoreIndex).toBeGreaterThan(-1);
            expect(hideLoadingIndex).toBeLessThan(showScoreIndex);
        });

        test('handles error status with valid JSON message, hides loading modal and does NOT show content modal', async () => {
            document.body.innerHTML += `
                <button type="button" data-action="open-match-status-modal" data-match-id="555">Status</button>
            `;

            global.fetch = jest.fn().mockResolvedValue({
                ok: false,
                status: 400,
                text: jest.fn().mockResolvedValue(JSON.stringify({ message: 'Invalid match status' })),
            });

            initializeMatchStatusModal();
            document.querySelector('[data-action="open-match-status-modal"]').click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(document.getElementById('headerResponseResponse').textContent).toBe('Invalid match status');
            expect(document.getElementById('headerResponse').style.display).not.toBe('none');

            // Verify loading modal was hidden and scoreStatusModal was NOT shown
            expect(callLog).toContain('hide:loadingModal');
            expect(callLog).not.toContain('show:scoreStatusModal');
        });

        test('handles network failure gracefully, hiding loading modal and displaying error', async () => {
            document.body.innerHTML += `
                <button type="button" data-action="open-match-status-modal" data-match-id="555">Status</button>
            `;

            global.fetch = jest.fn().mockRejectedValue(new Error('Network error'));

            initializeMatchStatusModal();
            document.querySelector('[data-action="open-match-status-modal"]').click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(document.getElementById('headerResponseResponse').textContent).toBe('Network error');
            expect(document.getElementById('headerResponse').style.display).not.toBe('none');

            expect(callLog).toContain('hide:loadingModal');
            expect(callLog).not.toContain('show:scoreStatusModal');
        });

        test('handles error status with invalid JSON by falling back to default message', async () => {
            document.body.innerHTML += `
                <button type="button" data-action="open-match-status-modal" data-match-id="555">Status</button>
            `;

            global.fetch = jest.fn().mockResolvedValue({
                ok: false,
                status: 500,
                text: jest.fn().mockResolvedValue('<html>Server Error</html>'),
            });

            initializeMatchStatusModal();
            document.querySelector('[data-action="open-match-status-modal"]').click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(document.getElementById('headerResponseResponse').textContent).toBe('An error occurred');
            expect(document.getElementById('headerResponse').style.display).not.toBe('none');
            expect(callLog).not.toContain('show:scoreStatusModal');
        });

        test('exercises realistic delayed Bootstrap 5 transitions: fast fetch during fade-in, content modal shown only after hidden.bs.modal', async () => {
            jest.useFakeTimers();
            try {
                document.body.innerHTML += `
                    <button type="button" data-action="open-match-status-modal" data-match-id="888">Status</button>
                `;

                const loadingEl = document.getElementById('loadingModal');
                const scoreModalEl = document.getElementById('scoreStatusModal');
                const transitionLog = [];

                const loadingInst = {
                    element: loadingEl,
                    show: jest.fn(function() {
                        transitionLog.push('show:loadingModal');
                        loadingEl._isTransitioning = true;
                        setTimeout(() => {
                            loadingEl.classList.add('show');
                            loadingEl._isTransitioning = false;
                            transitionLog.push('shown:loadingModal');
                            loadingEl.dispatchEvent(new Event('shown.bs.modal'));
                        }, 150);
                    }),
                    hide: jest.fn(function() {
                        transitionLog.push('hide:loadingModal');
                        if (loadingEl._isTransitioning) return;
                        loadingEl._isTransitioning = true;
                        setTimeout(() => {
                            loadingEl.classList.remove('show');
                            loadingEl._isTransitioning = false;
                            transitionLog.push('hidden:loadingModal');
                            loadingEl.dispatchEvent(new Event('hidden.bs.modal'));
                        }, 310);
                    }),
                    dispose: jest.fn(),
                };

                const scoreInst = {
                    element: scoreModalEl,
                    show: jest.fn(function() {
                        transitionLog.push('show:scoreStatusModal');
                        scoreModalEl.classList.add('show');
                    }),
                    hide: jest.fn(),
                    dispose: jest.fn(),
                };

                global.bootstrap.Modal.getInstance = jest.fn((el) => (el === loadingEl ? loadingInst : scoreInst));
                global.bootstrap.Modal.getOrCreateInstance = jest.fn((el) => (el === loadingEl ? loadingInst : scoreInst));

                // Fast fetch completes in 10ms while loading modal is still in mid-fade-in
                global.fetch = jest.fn().mockImplementation(() => new Promise((resolve) => {
                    setTimeout(() => {
                        resolve({
                            ok: true,
                            text: async () => '<div id="modalBody">Status options</div>',
                        });
                    }, 10);
                }));

                initializeMatchStatusModal();
                document.querySelector('[data-action="open-match-status-modal"][data-match-id="888"]').click();

                expect(transitionLog).toEqual(['show:loadingModal']);

                // Advance 10ms: fetch resolves
                jest.advanceTimersByTime(10);
                await Promise.resolve();

                // Loading modal still fading in; content modal must NOT be shown yet
                expect(transitionLog).not.toContain('show:scoreStatusModal');
                expect(transitionLog).not.toContain('hide:loadingModal');

                // Advance 140ms (150ms total): fade-in completes, shown.bs.modal dispatched
                jest.advanceTimersByTime(140);
                await Promise.resolve();

                // hide:loadingModal is now called, but content modal still NOT shown
                expect(transitionLog).toContain('shown:loadingModal');
                expect(transitionLog).toContain('hide:loadingModal');
                expect(transitionLog).not.toContain('show:scoreStatusModal');

                // Advance 300ms (450ms total): still fading out (needs 310ms)
                jest.advanceTimersByTime(300);
                await Promise.resolve();
                expect(transitionLog).not.toContain('show:scoreStatusModal');

                // Advance 10ms (460ms total = 150ms in + 310ms out): fade-out completes, hidden.bs.modal dispatched
                jest.advanceTimersByTime(10);
                await Promise.resolve();
                await Promise.resolve();
                await Promise.resolve();

                // ONLY NOW is scoreStatusModal shown!
                expect(transitionLog).toContain('hidden:loadingModal');
                expect(transitionLog).toContain('show:scoreStatusModal');

                const hiddenIndex = transitionLog.indexOf('hidden:loadingModal');
                const showScoreIndex = transitionLog.indexOf('show:scoreStatusModal');
                expect(showScoreIndex).toBeGreaterThan(hiddenIndex);
            } finally {
                jest.useRealTimers();
            }
        });
    });
});
