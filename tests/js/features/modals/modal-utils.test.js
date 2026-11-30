/**
 * @jest-environment jsdom
 */

import { showModal, hideModal, hideModalAsync, disposeModal, cleanupModalBackdrop, getModalElement } from '../../../../src/js/features/modals';

describe('features/modals/modal-utils', () => {
    let modalInstance;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();

        modalInstance = {
            show: jest.fn(),
            hide: jest.fn(),
            dispose: jest.fn(),
        };

        const ModalMock = jest.fn(() => modalInstance);
        ModalMock.getInstance = jest.fn(() => modalInstance);

        global.bootstrap = {
            Modal: ModalMock,
        };
    });

    afterEach(() => {
        delete global.bootstrap;
        document.body.innerHTML = '';
        jest.restoreAllMocks();
    });

    describe('getModalElement', () => {
        test('returns element for valid selector or element reference', () => {
            document.body.innerHTML = '<div id="testModal"></div>';
            const el = document.getElementById('testModal');
            expect(getModalElement('#testModal')).toBe(el);
            expect(getModalElement(el)).toBe(el);
            expect(getModalElement(null)).toBeNull();
            expect(getModalElement('')).toBeNull();
        });
    });

    describe('showModal', () => {
        test('instantiates bootstrap.Modal with element and calls show() when element exists', () => {
            document.body.innerHTML = '<div id="testModal"></div>';

            showModal('#testModal');

            const modalElement = document.getElementById('testModal');
            expect(global.bootstrap.Modal).toHaveBeenCalledTimes(1);
            expect(global.bootstrap.Modal).toHaveBeenCalledWith(modalElement);
            expect(modalInstance.show).toHaveBeenCalledTimes(1);
        });

        test('uses bootstrap.Modal.getOrCreateInstance if available', () => {
            document.body.innerHTML = '<div id="testModal"></div>';
            const getOrCreateMock = jest.fn(() => modalInstance);
            global.bootstrap.Modal.getOrCreateInstance = getOrCreateMock;

            showModal('#testModal');

            const modalElement = document.getElementById('testModal');
            expect(getOrCreateMock).toHaveBeenCalledWith(modalElement);
            expect(modalInstance.show).toHaveBeenCalledTimes(1);
        });

        test('accepts an HTMLElement directly', () => {
            document.body.innerHTML = '<div id="testModal"></div>';
            const modalElement = document.getElementById('testModal');

            showModal(modalElement);

            expect(global.bootstrap.Modal).toHaveBeenCalledWith(modalElement);
            expect(modalInstance.show).toHaveBeenCalledTimes(1);
        });

        test('does not instantiate bootstrap.Modal or throw when element does not exist', () => {
            expect(() => showModal('#nonExistentModal')).not.toThrow();

            expect(global.bootstrap.Modal).not.toHaveBeenCalled();
            expect(modalInstance.show).not.toHaveBeenCalled();
        });

        test('does not mark show as pending when modal is already shown, so hideModalAsync does not wait for the fallback', async () => {
            jest.useFakeTimers();
            try {
                document.body.innerHTML = '<div id="testModal" class="modal fade show"></div>';
                const el = document.getElementById('testModal');
                modalInstance._isShown = true;
                modalInstance._isTransitioning = false;
                // Bootstrap ignores show() on an already-shown modal and fires no events
                modalInstance.show.mockImplementation(() => {});
                modalInstance.hide.mockImplementation(() => {
                    setTimeout(() => el.dispatchEvent(new Event('hidden.bs.modal')), 310);
                });

                showModal(el);
                expect(modalInstance.show).toHaveBeenCalledTimes(1);
                expect(el._bsModalShowPending).not.toBe(true);

                let resolved = false;
                const promise = hideModalAsync(el).then(() => { resolved = true; });
                await Promise.resolve();
                expect(modalInstance.hide).toHaveBeenCalledTimes(1);

                jest.advanceTimersByTime(310);
                await promise;
                expect(resolved).toBe(true);
            } finally {
                jest.useRealTimers();
            }
        });

        test('marks show as pending only when a real transition starts', () => {
            document.body.innerHTML = '<div id="testModal" class="modal fade"></div>';
            const el = document.getElementById('testModal');
            modalInstance._isShown = false;
            modalInstance._isTransitioning = false;

            showModal(el);
            expect(el._bsModalShowPending).toBe(true);

            el.dispatchEvent(new Event('shown.bs.modal'));
            expect(el._bsModalShowPending).toBe(false);
        });

        test('handles null, undefined, empty string, or invalid selectors gracefully', () => {
            expect(() => showModal(null)).not.toThrow();
            expect(() => showModal(undefined)).not.toThrow();
            expect(() => showModal('')).not.toThrow();

            expect(global.bootstrap.Modal).not.toHaveBeenCalled();
            expect(modalInstance.show).not.toHaveBeenCalled();
        });

        test('uses the first element when selector matches multiple elements', () => {
            document.body.innerHTML = `
                <div class="multi-modal" id="firstModal"></div>
                <div class="multi-modal" id="secondModal"></div>
            `;

            showModal('.multi-modal');

            const firstModal = document.getElementById('firstModal');
            expect(global.bootstrap.Modal).toHaveBeenCalledTimes(1);
            expect(global.bootstrap.Modal).toHaveBeenCalledWith(firstModal);
            expect(modalInstance.show).toHaveBeenCalledTimes(1);
        });
    });

    describe('hideModal', () => {
        test('calls hide() on modal instance when element and instance exist', () => {
            document.body.innerHTML = '<div id="activeModal"></div>';

            hideModal('#activeModal');

            const modalElement = document.getElementById('activeModal');
            expect(global.bootstrap.Modal.getInstance).toHaveBeenCalledTimes(1);
            expect(global.bootstrap.Modal.getInstance).toHaveBeenCalledWith(modalElement);
            expect(modalInstance.hide).toHaveBeenCalledTimes(1);
        });

        test('does not call hide() or throw when element exists but getInstance returns null/undefined', () => {
            document.body.innerHTML = '<div id="orphanModal"></div>';
            global.bootstrap.Modal.getInstance.mockReturnValue(null);

            expect(() => hideModal('#orphanModal')).not.toThrow();

            const modalElement = document.getElementById('orphanModal');
            expect(global.bootstrap.Modal.getInstance).toHaveBeenCalledWith(modalElement);
            expect(modalInstance.hide).not.toHaveBeenCalled();
        });

        test('does not call getInstance() or throw when element does not exist', () => {
            expect(() => hideModal('#nonExistentModal')).not.toThrow();

            expect(global.bootstrap.Modal.getInstance).not.toHaveBeenCalled();
            expect(modalInstance.hide).not.toHaveBeenCalled();
        });

        test('handles null, undefined, empty string, or invalid selectors gracefully', () => {
            expect(() => hideModal(null)).not.toThrow();
            expect(() => hideModal(undefined)).not.toThrow();
            expect(() => hideModal('')).not.toThrow();

            expect(global.bootstrap.Modal.getInstance).not.toHaveBeenCalled();
            expect(modalInstance.hide).not.toHaveBeenCalled();
        });

        test('uses the first element when selector matches multiple elements', () => {
            document.body.innerHTML = `
                <div class="multi-modal" id="firstModal"></div>
                <div class="multi-modal" id="secondModal"></div>
            `;

            hideModal('.multi-modal');

            const firstModal = document.getElementById('firstModal');
            expect(global.bootstrap.Modal.getInstance).toHaveBeenCalledTimes(1);
            expect(global.bootstrap.Modal.getInstance).toHaveBeenCalledWith(firstModal);
            expect(modalInstance.hide).toHaveBeenCalledTimes(1);
        });
    });

    describe('disposeModal', () => {
        test('calls dispose() on modal instance if exists', () => {
            document.body.innerHTML = '<div id="disposableModal"></div>';

            disposeModal('#disposableModal');

            const modalElement = document.getElementById('disposableModal');
            expect(global.bootstrap.Modal.getInstance).toHaveBeenCalledWith(modalElement);
            expect(modalInstance.dispose).toHaveBeenCalledTimes(1);
        });

        test('handles missing element or missing instance gracefully', () => {
            expect(() => disposeModal('#nonExistent')).not.toThrow();
            document.body.innerHTML = '<div id="noInstance"></div>';
            global.bootstrap.Modal.getInstance.mockReturnValue(null);
            expect(() => disposeModal('#noInstance')).not.toThrow();
        });
    });

    describe('cleanupModalBackdrop', () => {
        test('removes all .modal-backdrop elements and clears body styles/classes when no modal is visible', () => {
            document.body.className = 'modal-open some-other-class';
            document.body.style.overflow = 'hidden';
            document.body.style.paddingRight = '15px';
            document.body.innerHTML = `
                <div class="modal-backdrop fade show"></div>
                <div class="modal-backdrop fade show"></div>
                <div id="content">Page content</div>
            `;

            cleanupModalBackdrop();

            expect(document.querySelectorAll('.modal-backdrop').length).toBe(0);
            expect(document.body.classList.contains('modal-open')).toBe(false);
            expect(document.body.classList.contains('some-other-class')).toBe(true);
            expect(document.body.style.overflow).toBe('');
            expect(document.body.style.paddingRight).toBe('');
        });

        test('leaves backdrop and modal-open intact if another modal is currently visible (.modal.show)', () => {
            document.body.className = 'modal-open';
            document.body.innerHTML = `
                <div class="modal show" id="stillOpenModal"></div>
                <div class="modal-backdrop fade show"></div>
            `;

            cleanupModalBackdrop();

            expect(document.querySelectorAll('.modal-backdrop').length).toBe(1);
            expect(document.body.classList.contains('modal-open')).toBe(true);
        });
    });

    describe('hideModalAsync', () => {
        test('resolves immediately when modal is not shown or element missing', async () => {
            await expect(hideModalAsync('#nonExistent')).resolves.toBeUndefined();

            document.body.innerHTML = '<div id="hiddenModal"></div>';
            await expect(hideModalAsync('#hiddenModal')).resolves.toBeUndefined();
            expect(modalInstance.hide).toHaveBeenCalled();
        });

        test('waits for hidden.bs.modal event when modal is shown', async () => {
            document.body.innerHTML = '<div id="visibleModal" class="modal show"></div>';
            const modalEl = document.getElementById('visibleModal');

            const promise = hideModalAsync('#visibleModal');
            expect(modalInstance.hide).toHaveBeenCalled();

            // Dispatch hidden.bs.modal
            modalEl.dispatchEvent(new Event('hidden.bs.modal'));
            await expect(promise).resolves.toBeUndefined();
        });

        test('does not resolve on absent .show while show transition is pending; waits for shown then hidden', async () => {
            jest.useFakeTimers();
            try {
                document.body.innerHTML = '<div id="pendingModal" class="modal fade"></div>';
                const modalEl = document.getElementById('pendingModal');

                // Mark show pending (as showModal does)
                modalEl._bsModalShowPending = true;

                const events = [];
                modalInstance.hide = jest.fn(() => {
                    events.push('hide');
                    setTimeout(() => {
                        modalEl.classList.remove('show');
                        modalEl.dispatchEvent(new Event('hidden.bs.modal'));
                        events.push('hidden');
                    }, 310);
                });

                let resolved = false;
                const promise = hideModalAsync('#pendingModal').then(() => {
                    resolved = true;
                });

                // Immediately: show is pending, so hide must NOT have been called yet
                expect(modalInstance.hide).not.toHaveBeenCalled();
                expect(resolved).toBe(false);

                // Modal completes fade-in:
                modalEl.classList.add('show');
                modalEl.dispatchEvent(new Event('shown.bs.modal'));
                await Promise.resolve();

                // Now hide has been called
                expect(modalInstance.hide).toHaveBeenCalledTimes(1);
                expect(resolved).toBe(false);

                // Fast forward 310ms for fade-out to finish
                jest.advanceTimersByTime(310);
                await promise;

                expect(resolved).toBe(true);
                expect(events).toEqual(['hide', 'hidden']);
            } finally {
                jest.useRealTimers();
            }
        });

        test('resolves via safety fallback timeout >= 700ms when hidden event is genuinely absent', async () => {
            jest.useFakeTimers();
            try {
                document.body.innerHTML = '<div id="stuckModal" class="modal show"></div>';

                let resolved = false;
                const promise = hideModalAsync('#stuckModal', 500).then(() => {
                    resolved = true;
                });

                expect(modalInstance.hide).toHaveBeenCalledTimes(1);

                // Even though caller asked for 500ms, minimum safe timeout is >= 700ms
                jest.advanceTimersByTime(650);
                await Promise.resolve();
                expect(resolved).toBe(false);

                // At 700ms, safety timeout triggers and resolves
                jest.advanceTimersByTime(50);
                await promise;
                expect(resolved).toBe(true);
            } finally {
                jest.useRealTimers();
            }
        });
    });
});
