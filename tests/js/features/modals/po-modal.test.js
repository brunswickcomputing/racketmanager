/**
 * @jest-environment jsdom
 */

import { initializePOModal, openPurchaseOrderModal } from '../../../../src/js/features/modals/po-modal.js';
import { setPurchaseOrder, initializeSetPurchaseOrder } from '../../../../src/js/features/modals/po-set-purchase-order.js';

describe('features/modals/po-modal', () => {
    let callLog;
    let modalInstance;

    beforeEach(() => {
        document.body.innerHTML = `
            <div id="POModal"></div>
            <div id="POUpdateResponse" style="display:none;"><div id="POUpdateResponseText"></div></div>
            <button id="POModalLink" data-invoice-id="INV-999">View PO</button>
            <div id="loadingModal"></div>
            <div id="invoiceAlert" style="display:none;"><span id="invoiceResponse"></span></div>
            <div id="invoiceDetails"></div>
        `;
        window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'nonce-rm' };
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

    describe('initializePOModal & openPurchaseOrderModal', () => {
        test('reads invoiceId from trigger dataset, hides loading modal BEFORE showing content modal', async () => {
            global.fetch = jest.fn().mockResolvedValue({
                ok: true,
                text: jest.fn().mockResolvedValue('<div id="poContent">PO Details</div>'),
            });

            const loaded = jest.fn();
            document.addEventListener('rm:content-loaded', loaded);
            initializePOModal();
            const trigger = document.getElementById('POModalLink');
            trigger.click();

            expect(global.fetch).toHaveBeenCalledWith(
                '/wp-admin/admin-ajax.php',
                expect.objectContaining({
                    method: 'POST',
                    body: expect.stringContaining('invoiceId=INV-999'),
                })
            );

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(document.getElementById('POModal').innerHTML).toBe('<div id="poContent">PO Details</div>');
            expect(loaded).toHaveBeenCalledTimes(1);
            expect(loaded.mock.calls[0][0].detail.container).toBe(document.getElementById('POModal'));
            document.removeEventListener('rm:content-loaded', loaded);

            // Verify order: loading modal is hidden before POModal is shown
            const hideLoadingIndex = callLog.indexOf('hide:loadingModal');
            const showPOIndex = callLog.indexOf('show:POModal');

            expect(hideLoadingIndex).toBeGreaterThan(-1);
            expect(showPOIndex).toBeGreaterThan(-1);
            expect(hideLoadingIndex).toBeLessThan(showPOIndex);
        });

        test('exposes legacy window.Racketmanager.POModal shim', () => {
            initializePOModal();
            expect(typeof window.Racketmanager.POModal).toBe('function');
        });

        test('handles error status with valid JSON message, hides loading modal and does not show POModal', async () => {
            global.fetch = jest.fn().mockResolvedValue({
                ok: false,
                status: 404,
                text: jest.fn().mockResolvedValue(JSON.stringify({ message: 'Purchase order not found' })),
            });

            initializePOModal();
            document.getElementById('POModalLink').click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(document.getElementById('POUpdateResponseText').textContent).toBe('Purchase order not found');
            expect(document.getElementById('POUpdateResponse').style.display).not.toBe('none');

            expect(callLog).toContain('hide:loadingModal');
            expect(callLog).not.toContain('show:POModal');
        });

        test('handles network failure gracefully', async () => {
            global.fetch = jest.fn().mockRejectedValue(new Error('Network disconnected'));

            initializePOModal();
            document.getElementById('POModalLink').click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(document.getElementById('POUpdateResponseText').textContent).toBe('Network disconnected');
            expect(document.getElementById('POUpdateResponse').style.display).not.toBe('none');

            expect(callLog).toContain('hide:loadingModal');
            expect(callLog).not.toContain('show:POModal');
        });

        test('handles error status with invalid JSON by falling back to default message', async () => {
            global.fetch = jest.fn().mockResolvedValue({
                ok: false,
                status: 500,
                text: jest.fn().mockResolvedValue('<html>Server Error</html>'),
            });

            initializePOModal();
            document.getElementById('POModalLink').click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(document.getElementById('POUpdateResponseText').textContent).toBe('Error loading modal');
            expect(document.getElementById('POUpdateResponse').style.display).not.toBe('none');
            expect(callLog).not.toContain('show:POModal');
        });

        test('exercises realistic delayed Bootstrap 5 transitions: fast fetch during fade-in, POModal shown only after hidden.bs.modal', async () => {
            jest.useFakeTimers();
            try {
                const loadingEl = document.getElementById('loadingModal');
                const poModalEl = document.getElementById('POModal');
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

                const poInst = {
                    element: poModalEl,
                    show: jest.fn(function() {
                        transitionLog.push('show:POModal');
                        poModalEl.classList.add('show');
                    }),
                    hide: jest.fn(),
                    dispose: jest.fn(),
                };

                global.bootstrap.Modal.getInstance = jest.fn((el) => (el === loadingEl ? loadingInst : poInst));
                global.bootstrap.Modal.getOrCreateInstance = jest.fn((el) => (el === loadingEl ? loadingInst : poInst));

                // Fast fetch completes in 10ms while loading modal is still fading in
                global.fetch = jest.fn().mockImplementation(() => new Promise((resolve) => {
                    setTimeout(() => {
                        resolve({
                            ok: true,
                            text: async () => '<div id="poContent">PO Details</div>',
                        });
                    }, 10);
                }));

                initializePOModal();
                document.getElementById('POModalLink').click();

                expect(transitionLog).toEqual(['show:loadingModal']);

                // Advance 10ms: fetch resolves
                jest.advanceTimersByTime(10);
                await Promise.resolve();

                // Loading modal still fading in; POModal must NOT be shown yet
                expect(transitionLog).not.toContain('show:POModal');
                expect(transitionLog).not.toContain('hide:loadingModal');

                // Advance 140ms (150ms total): fade-in completes, shown.bs.modal dispatched
                jest.advanceTimersByTime(140);
                await Promise.resolve();

                // hide:loadingModal is now called, but POModal still NOT shown
                expect(transitionLog).toContain('shown:loadingModal');
                expect(transitionLog).toContain('hide:loadingModal');
                expect(transitionLog).not.toContain('show:POModal');

                // Advance 300ms (450ms total): still fading out (needs 310ms)
                jest.advanceTimersByTime(300);
                await Promise.resolve();
                expect(transitionLog).not.toContain('show:POModal');

                // Advance 10ms (460ms total): fade-out completes, hidden.bs.modal dispatched
                jest.advanceTimersByTime(10);
                await Promise.resolve();
                await Promise.resolve();
                await Promise.resolve();

                // ONLY NOW is POModal shown!
                expect(transitionLog).toContain('hidden:loadingModal');
                expect(transitionLog).toContain('show:POModal');

                const hiddenIndex = transitionLog.indexOf('hidden:loadingModal');
                const showPOIndex = transitionLog.indexOf('show:POModal');
                expect(showPOIndex).toBeGreaterThan(hiddenIndex);
            } finally {
                jest.useRealTimers();
            }
        });
    });

    describe('setPurchaseOrder', () => {
        test('submits PO update form via fetch and updates invoice details on success', async () => {
            document.body.innerHTML += `
                <form id="poForm">
                    <input name="purchaseOrder" value="PO-12345" />
                    <button id="poSubmit" type="button" data-action="set-purchase-order"></button>
                </form>
            `;

            global.fetch = jest.fn().mockResolvedValue({
                ok: true,
                json: jest.fn().mockResolvedValue({
                    success: true,
                    data: {
                        msg: 'PO Updated Successfully',
                        modal: 'POModal',
                        invoice: '<p>Updated invoice HTML</p>',
                    },
                }),
            });

            initializeSetPurchaseOrder();
            const submitBtn = document.getElementById('poSubmit');
            submitBtn.click();

            expect(global.fetch).toHaveBeenCalledWith(
                '/wp-admin/admin-ajax.php',
                expect.objectContaining({
                    method: 'POST',
                    body: expect.stringContaining('action=racketmanager_set_purchase_order'),
                })
            );

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(document.getElementById('invoiceResponse').innerHTML).toBe('PO Updated Successfully');
            expect(document.getElementById('invoiceDetails').innerHTML).toBe('<p>Updated invoice HTML</p>');
            expect(callLog).toContain('hide:POModal');
        });

        test('handles validation error from backend using realistic err_flds/err_msgs payload', async () => {
            document.body.innerHTML += `
                <form id="poForm">
                    <input name="poNumber" id="poNumber" value="" />
                    <div id="poNumberFeedback"></div>
                    <button id="poSubmit" type="button" data-action="set-purchase-order"></button>
                </form>
            `;

            global.fetch = jest.fn().mockResolvedValue({
                ok: false,
                status: 400,
                json: jest.fn().mockResolvedValue({
                    success: false,
                    data: {
                        msg: 'Unable to set purchase order',
                        err_flds: ['poNumber'],
                        err_msgs: ['Purchase order number is required'],
                    },
                }),
            });

            initializeSetPurchaseOrder();
            const submitBtn = document.getElementById('poSubmit');
            submitBtn.click();

            await new Promise((resolve) => setTimeout(resolve, 0));

            expect(document.getElementById('POUpdateResponse').style.display).not.toBe('none');
            expect(document.getElementById('POUpdateResponseText').innerHTML).toBe('Unable to set purchase order');
            expect(document.getElementById('poNumber').classList.contains('is-invalid')).toBe(true);
            expect(document.getElementById('poNumberFeedback').innerHTML).toBe('Purchase order number is required');
        });

        test('handles invalid form submission gracefully', async () => {
            global.fetch = jest.fn();
            const res = await setPurchaseOrder(null, null);
            expect(res).toBe(false);
            expect(global.fetch).not.toHaveBeenCalled();
        });
    });
});
