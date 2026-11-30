/**
 * @jest-environment jsdom
 */

import { openPartnerModal, savePartner, initializePartnerModal } from '../../../../src/js/features/modals/partner-modal.js';
import * as pricingModule from '../../../../src/js/features/pricing/pricing.js';

describe('features/modals/partner-modal', () => {
    let modalInstance;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
        window.ajax_var = {
            url: '/wp-admin/admin-ajax.php',
            ajax_nonce: 'nonce-modal-test'
        };

        modalInstance = {
            show: jest.fn(),
            hide: jest.fn(),
            dispose: jest.fn(),
        };

        const ModalMock = jest.fn(() => modalInstance);
        ModalMock.getInstance = jest.fn(() => modalInstance);
        ModalMock.getOrCreateInstance = jest.fn(() => modalInstance);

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

    describe('openPartnerModal', () => {
        test('does nothing if eventId is not provided', async () => {
            global.fetch = jest.fn();
            await openPartnerModal(null, null);
            expect(global.fetch).not.toHaveBeenCalled();
        });

        test('loads modal HTML via fetch and calls modal show', async () => {
            document.body.innerHTML = `
                <div id="liEventDetails"></div>
                <input type="checkbox" id="event-10" />
                <input id="playerId" value="player-1" />
                <input id="playerGender" value="M" />
                <input id="season" value="2024" />
                <input id="tournamentDateEnd" value="2024-08-31" />
                <input id="tournamentId" value="tourn-99" />
                <input id="partnerId-10" value="partner-4" />
                <div id="partnerModal"></div>
                <div id="partnerResponse" style="display:none;"><div id="partnerResponseText"></div></div>
            `;

            global.fetch = jest.fn().mockResolvedValue({
                ok: true,
                text: jest.fn().mockResolvedValue('<div>Modal Content</div>'),
            });

            const fakeEvt = { preventDefault: jest.fn() };
            await openPartnerModal(fakeEvt, 10);

            expect(fakeEvt.preventDefault).toHaveBeenCalled();
            expect(document.getElementById('event-10').checked).toBe(true);
            expect(global.fetch).toHaveBeenCalledWith(
                '/wp-admin/admin-ajax.php',
                expect.objectContaining({
                    method: 'POST',
                    headers: expect.objectContaining({
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    }),
                    body: expect.stringContaining('action=racketmanager_team_partner'),
                })
            );

            expect(modalInstance.show).toHaveBeenCalled();
            expect(document.getElementById('partnerModal').getAttribute('data-event')).toBe('10');
            expect(document.getElementById('partnerModal').innerHTML).toBe('<div>Modal Content</div>');
            expect(document.getElementById('liEventDetails').classList.contains('is-loading')).toBe(false);
        });

        test('destroys existing autocomplete controllers in modal on reload', async () => {
            document.body.innerHTML = `
                <div id="liEventDetails"></div>
                <input type="checkbox" id="event-10" />
                <div id="partnerModal">
                    <input id="oldInput" />
                </div>
            `;

            const destroyMock = jest.fn();
            document.getElementById('oldInput')._autocompleteController = {
                destroy: destroyMock,
            };

            global.fetch = jest.fn().mockResolvedValue({
                ok: true,
                text: jest.fn().mockResolvedValue('<div>Fresh Content</div>'),
            });

            await openPartnerModal(null, 10);

            expect(destroyMock).toHaveBeenCalled();
            expect(document.getElementById('partnerModal').innerHTML).toBe('<div>Fresh Content</div>');
        });

        test('handles fetch HTTP error gracefully', async () => {
            document.body.innerHTML = `
                <div id="liEventDetails"></div>
                <input type="checkbox" id="event-10" />
                <div id="partnerModal"></div>
                <div id="partnerResponse" style="display:none;"><div id="partnerResponseText"></div></div>
            `;

            global.fetch = jest.fn().mockResolvedValue({
                ok: false,
                status: 500,
                statusText: 'Server Error',
                json: jest.fn().mockResolvedValue({ message: 'Server failure' }),
            });

            await openPartnerModal(null, 10);

            expect(document.getElementById('partnerResponse').style.display).not.toBe('none');
            expect(document.getElementById('liEventDetails').classList.contains('is-loading')).toBe(false);
        });
    });

    describe('savePartner', () => {
        test('exits early if link or form is invalid', async () => {
            global.fetch = jest.fn();
            await savePartner(null);
            await savePartner({});
            expect(global.fetch).not.toHaveBeenCalled();
        });

        test('serializes form, calls fetch and updates partner ID and Name and event price', async () => {
            const spyPrice = jest.spyOn(pricingModule, 'setEventPrice').mockImplementation(() => {});
            document.body.innerHTML = `
                <div id="partnerModal"></div>
                <div id="partnerResponse" style="display:none;"><div id="partnerResponseText"></div></div>
                <input id="partnerId-10" value="" />
                <div id="partnerName-10"></div>
                <input type="checkbox" id="event-10" />
                <form id="partnerForm">
                    <input name="test_partner" value="val" />
                    <button id="saveBtn" type="button"></button>
                </form>
            `;

            global.fetch = jest.fn().mockResolvedValue({
                ok: true,
                json: jest.fn().mockResolvedValue({
                    success: true,
                    data: ['partnerModal', 'player-88', 'Jane Smith', 10],
                }),
            });

            const btn = document.getElementById('saveBtn');
            await savePartner(btn);

            expect(global.fetch).toHaveBeenCalledWith(
                '/wp-admin/admin-ajax.php',
                expect.objectContaining({
                    method: 'POST',
                    body: expect.stringContaining('action=racketmanager_validate_partner'),
                })
            );

            expect(document.getElementById('partnerId-10').value).toBe('player-88');
            expect(document.getElementById('partnerName-10').textContent).toBe('Jane Smith');
            expect(document.getElementById('event-10').checked).toBe(true);
            expect(modalInstance.hide).toHaveBeenCalled();
            expect(spyPrice).toHaveBeenCalledWith(10);

            spyPrice.mockRestore();
        });

        test('handles validation error from backend with err_flds and err_msgs', async () => {
            document.body.innerHTML = `
                <div id="partnerModal"></div>
                <div id="partnerResponse" style="display:none;"><div id="partnerResponseText"></div></div>
                <form id="partnerForm">
                    <input name="partner" id="partner" value="" />
                    <div id="partnerFeedback"></div>
                    <button id="saveBtn" type="button"></button>
                </form>
            `;

            global.fetch = jest.fn().mockResolvedValue({
                ok: false,
                status: 400,
                json: jest.fn().mockResolvedValue({
                    success: false,
                    data: {
                        msg: 'Please select a partner',
                        err_flds: ['partner'],
                        err_msgs: ['Partner is required'],
                    },
                }),
            });

            const btn = document.getElementById('saveBtn');
            await savePartner(btn);

            expect(document.getElementById('partnerResponse').style.display).not.toBe('none');
            expect(document.getElementById('partnerResponseText').innerHTML).toBe('Please select a partner');
            expect(document.getElementById('partner').classList.contains('is-invalid')).toBe(true);
            expect(document.getElementById('partnerFeedback').innerHTML).toBe('Partner is required');
        });
    });

    describe('initializePartnerModal', () => {
        test('attaches event listeners to open modal and set partner buttons', async () => {
            document.body.innerHTML = `
                <div id="liEventDetails"></div>
                <input type="checkbox" id="event-15" />
                <div id="partnerModal"></div>
                <button id="openBtn" data-action="open-partner-modal" data-event-id="15"></button>
                <form id="savePartnerForm">
                    <button id="setBtn" data-action="set-partner"></button>
                </form>
            `;

            global.fetch = jest.fn().mockResolvedValue({
                ok: true,
                text: jest.fn().mockResolvedValue('<div>Content</div>'),
                json: jest.fn().mockResolvedValue({ success: true, data: [] }),
            });

            initializePartnerModal();

            document.getElementById('openBtn').click();
            expect(global.fetch).toHaveBeenCalled();

            document.getElementById('setBtn').click();
            expect(global.fetch).toHaveBeenCalledTimes(2);
        });
    });
});
