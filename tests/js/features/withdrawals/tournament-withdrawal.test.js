/**
 * @jest-environment jsdom
 */

import { openWithdrawalModal, confirmTournamentWithdraw, initializeTournamentWithdrawal } from '../../../../src/js/features/withdrawals/tournament-withdrawal.js';
import * as pricingModule from '../../../../src/js/features/pricing/pricing.js';
import * as modalCheckboxes from '../../../../src/js/features/modals/has-modal-checkboxes.js';
import * as modalUtils from '../../../../src/js/features/modals/modal-utils.js';

describe('features/withdrawals/tournament-withdrawal', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'nonce-withdraw-123'
        };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    describe('openWithdrawalModal', () => {
        test('loads withdrawal modal UI and opens modal', async () => {
            document.body.innerHTML = `
                <div id="liEventDetails"></div>
                <input id="eventsEntered" value="1,2" />
                <input id="tournamentId" value="44" />
                <input id="playerId" value="101" />
                <div id="partnerModal"></div>
                <div id="withdrawResponse"><div id="withdrawResponseText"></div></div>
                <div id="entryAlert"><div id="entryAlertResponse"></div></div>
            `;

            const spyShowModal = jest.spyOn(modalUtils, 'showModal').mockImplementation(() => {});

            global.fetch.mockResolvedValueOnce({
                ok: true,
                text: async () => '<div>Withdrawal confirmation</div>'
            });

            const fakeEvt = { preventDefault: jest.fn() };
            await openWithdrawalModal(fakeEvt);

            expect(fakeEvt.preventDefault).toHaveBeenCalled();
            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_tournament_withdrawal'),
            }));
            const bodyStr = global.fetch.mock.calls[0][1].body;
            expect(bodyStr).toContain('tournamentId=44');
            expect(bodyStr).toContain('playerId=101');
            expect(bodyStr).toContain('eventsEntered=1%2C2');

            expect(document.getElementById('partnerModal').innerHTML).toBe('<div>Withdrawal confirmation</div>');
            expect(spyShowModal).toHaveBeenCalledWith(document.getElementById('partnerModal'));

            // Error branch
            global.fetch.mockResolvedValueOnce({
                ok: false,
                status: 400,
                statusText: 'Bad Request',
                text: async () => ''
            });

            await openWithdrawalModal(fakeEvt);
            expect(document.getElementById('entryAlert').style.display).not.toBe('none');

            spyShowModal.mockRestore();
        });
    });

    describe('confirmTournamentWithdraw', () => {
        test('submits withdrawal, unchecks events, updates total price, and shows alert', async () => {
            const spyPrice = jest.spyOn(pricingModule, 'updateTotalPrice').mockImplementation(() => {});
            const spyCheckToggle = jest.spyOn(modalCheckboxes, 'checkToggle').mockImplementation(() => {});
            const spyHideModal = jest.spyOn(modalUtils, 'hideModal').mockImplementation(() => {});

            document.body.innerHTML = `
                <input id="tournamentId" value="44" />
                <input id="playerId" value="101" />
                <input type="checkbox" class="form-check--event" checked />
                <div id="withdrawResponse"><div id="withdrawResponseText"></div></div>
                <div id="entryAlert"><div id="entryAlertResponse"></div></div>
                <div id="partnerModal"></div>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: 'Successfully withdrawn'
                })
            });

            await confirmTournamentWithdraw();

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_confirm_tournament_withdrawal'),
            }));
            const bodyStr = global.fetch.mock.calls[0][1].body;
            expect(bodyStr).toContain('tournamentId=44');
            expect(bodyStr).toContain('playerId=101');

            expect(document.querySelector('.form-check--event').checked).toBe(false);
            expect(spyCheckToggle).toHaveBeenCalled();
            expect(spyPrice).toHaveBeenCalled();
            expect(document.getElementById('entryAlert').className).toContain('alert--success');
            expect(document.getElementById('entryAlertResponse').textContent).toBe('Successfully withdrawn');
            expect(spyHideModal).toHaveBeenCalledWith(document.getElementById('partnerModal'));

            spyPrice.mockRestore();
            spyCheckToggle.mockRestore();
            spyHideModal.mockRestore();
        });
    });

    describe('initializeTournamentWithdrawal', () => {
        test('delegates clicks to open and confirm withdrawal modal', async () => {
            document.body.innerHTML = `
                <button id="tournamentWithdraw"></button>
                <button data-action="confirm-tournament-withdrawal"></button>
            `;

            global.fetch.mockResolvedValue({
                ok: true,
                text: async () => '<div>Modal</div>',
                json: async () => ({ success: true })
            });

            initializeTournamentWithdrawal();

            document.getElementById('tournamentWithdraw').click();
            expect(global.fetch).toHaveBeenCalled();

            global.fetch.mockClear();

            document.querySelector('[data-action="confirm-tournament-withdrawal"]').click();
            expect(global.fetch).toHaveBeenCalled();
        });
    });
});
