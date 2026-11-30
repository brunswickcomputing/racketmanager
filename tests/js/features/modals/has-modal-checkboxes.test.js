/**
 * @jest-environment jsdom
 */

import { initializeHasModalCheckboxes, checkToggle } from '../../../../src/js/features/modals/has-modal-checkboxes.js';
import * as partnerModalModule from '../../../../src/js/features/modals/partner-modal.js';
import * as pricingModule from '../../../../src/js/features/pricing/pricing.js';

describe('features/modals/has-modal-checkboxes', () => {
    let spyOpenPartner;
    let spySetPrice;
    let spyClearPrice;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();

        spyOpenPartner = jest.spyOn(partnerModalModule, 'openPartnerModal').mockImplementation(() => {});
        spySetPrice = jest.spyOn(pricingModule, 'setEventPrice').mockImplementation(() => {});
        spyClearPrice = jest.spyOn(pricingModule, 'clearEventPrice').mockImplementation(() => {});
    });

    afterEach(() => {
        spyOpenPartner.mockRestore();
        spySetPrice.mockRestore();
        spyClearPrice.mockRestore();
        document.body.innerHTML = '';
    });

    test('opens partner modal when doubles checkbox is checked', () => {
        document.body.innerHTML = `
            <div id="liEventDetails"></div>
            <input type="checkbox" class="hasModal" id="event-42" aria-controls="ctrl-42" />
            <div id="ctrl-42" class="is-doubles form-checkboxes__conditional--hidden"></div>
            <input id="partnerId-42" value="" />
            <span id="partnerName-42"></span>
        `;

        initializeHasModalCheckboxes();
        const chk = document.getElementById('event-42');
        chk.click();

        expect(spyOpenPartner).toHaveBeenCalledWith(expect.any(Object), '42');
        expect(document.getElementById('ctrl-42').classList.contains('form-checkboxes__conditional--hidden')).toBe(false);
    });

    test('clears partner data and price when doubles checkbox is unchecked', () => {
        document.body.innerHTML = `
            <div id="liEventDetails" class="is-loading"></div>
            <input type="checkbox" class="hasModal" id="event-42" aria-controls="ctrl-42" checked />
            <div id="ctrl-42" class="is-doubles"></div>
            <input id="partnerId-42" value="99" />
            <span id="partnerName-42">John Doe</span>
        `;

        initializeHasModalCheckboxes();
        const chk = document.getElementById('event-42');
        chk.click(); // Unchecks

        expect(document.getElementById('partnerId-42').value).toBe('');
        expect(document.getElementById('partnerName-42').innerHTML).toBe('');
        expect(spyClearPrice).toHaveBeenCalledWith('42');
        expect(document.getElementById('liEventDetails').classList.contains('is-loading')).toBe(false);
        expect(document.getElementById('ctrl-42').classList.contains('form-checkboxes__conditional--hidden')).toBe(true);
    });

    test('updates pricing for singles checkbox (without .is-doubles)', () => {
        document.body.innerHTML = `
            <div id="liEventDetails"></div>
            <input type="checkbox" class="hasModal" id="event-88" aria-controls="ctrl-88" />
            <div id="ctrl-88" class=""></div>
        `;

        initializeHasModalCheckboxes();
        const chk = document.getElementById('event-88');

        chk.click(); // Check
        expect(spySetPrice).toHaveBeenCalledWith('88');

        chk.click(); // Uncheck
        expect(spyClearPrice).toHaveBeenCalledWith('88');
    });
});
