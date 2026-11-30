/**
 * @jest-environment jsdom
 */

import { initializePartnerLookup } from '../../../../src/js/features/autocomplete/partner-lookup.js';
import * as playerUtils from '../../../../src/js/utils/player-utils.js';

describe('features/autocomplete/partner-lookup', () => {
    let getPlayerDetailsSpy;

    beforeEach(() => {
        // Matches real templates/event/partner-modal.php DOM
        document.body.innerHTML = `
            <div id="modal-container">
                <form id="team-partner" action="#" method="post">
                    <div id="partnerResponse" class="alert_rm alert--danger" style="display: none;">
                        <span id="partnerResponseText"></span>
                    </div>
                    <div class="form-floating">
                        <input type="text" class="form-control partner-name" id="partner" name="partner" value="" />
                        <label for="partner">Partner name</label>
                        <div id="partnerFeedback" class="invalid-feedback"></div>
                    </div>
                    <div class="form-floating">
                        <input type="text" class="form-control partner-btm" id="partnerBTM" name="partnerBTM" value="" />
                        <label for="partnerBTM">Partner LTA Number</label>
                        <div id="partnerBTM-feedback" class="invalid-feedback"></div>
                    </div>
                    <input type="hidden" name="partnerId" id="partnerId" value="" />
                    <input type="hidden" id="partnerGender" value="F" />
                    <input type="hidden" id="partnerContactno" value="" />
                    <input type="hidden" id="partnerContactemail" value="" />
                </form>
            </div>
        `;
        getPlayerDetailsSpy = jest.spyOn(playerUtils, 'getPlayerDetails');
    });

    afterEach(() => {
        jest.restoreAllMocks();
    });

    test('initializes partner name autocomplete and populates fields on selection', async () => {
        const dummyPlayers = [
            {
                value: 'Sarah Connor',
                playerId: '202',
                contactno: '07000111222',
                user_email: 'sarah@example.com',
                btm: '887766'
            }
        ];
        getPlayerDetailsSpy.mockResolvedValue(dummyPlayers);

        initializePartnerLookup();

        const input = document.getElementById('partner');
        input.value = 'Sa';
        input.dispatchEvent(new Event('input'));

        await Promise.resolve();
        await Promise.resolve();

        expect(getPlayerDetailsSpy).toHaveBeenCalledWith(
            'name',
            'Sa',
            null,
            '#partnerFeedback',
            'F',
            expect.any(AbortSignal)
        );

        const menu = document.getElementById('partner-dropdown');
        expect(menu).not.toBeNull();
        expect(menu.classList.contains('show')).toBe(true);
        expect(menu.children[0].textContent).toBe('Sarah Connor');

        // Select the item
        menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));

        expect(input.value).toBe('Sarah Connor');
        expect(document.getElementById('partnerId').value).toBe('202');
        expect(document.getElementById('partnerContactno').value).toBe('07000111222');
        expect(document.getElementById('partnerContactemail').value).toBe('sarah@example.com');
        expect(document.getElementById('partnerBTM').value).toBe('887766');

        input._autocompleteController?.destroy();
        document.getElementById('partnerBTM')._autocompleteController?.destroy();
    });

    test('choosing a partner by name and then tabbing through sibling BTM field does NOT clear partner details', async () => {
        const dummyPlayers = [
            {
                value: 'Sarah Connor',
                playerId: '202',
                contactno: '07000111222',
                user_email: 'sarah@example.com',
                btm: '887766'
            }
        ];
        getPlayerDetailsSpy.mockResolvedValue(dummyPlayers);

        initializePartnerLookup();

        const nameInput = document.getElementById('partner');
        const btmInput = document.getElementById('partnerBTM');

        nameInput.value = 'Sa';
        nameInput.dispatchEvent(new Event('input'));
        await Promise.resolve();
        await Promise.resolve();

        const menu = document.getElementById('partner-dropdown');
        menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));

        // Name and BTM were populated
        expect(nameInput.value).toBe('Sarah Connor');
        expect(btmInput.value).toBe('887766');
        expect(document.getElementById('partnerId').value).toBe('202');

        // User tabs into sibling BTM field
        btmInput.focus();
        btmInput.dispatchEvent(new Event('focus'));

        // User does not change anything and tabs away (blur)
        btmInput.blur();
        btmInput.dispatchEvent(new Event('blur'));

        // Partner details and IDs MUST remain intact
        expect(document.getElementById('partnerId').value).toBe('202');
        expect(nameInput.value).toBe('Sarah Connor');
        expect(btmInput.value).toBe('887766');
        expect(document.getElementById('partnerContactno').value).toBe('07000111222');
        expect(document.getElementById('partnerContactemail').value).toBe('sarah@example.com');

        nameInput._autocompleteController?.destroy();
        btmInput._autocompleteController?.destroy();
    });

    test('pre-filled partner fields are not cleared on unchanged focus and blur', () => {
        // Pre-fill existing partner in DOM (e.g. editing registration)
        document.getElementById('partner').value = 'John Doe';
        document.getElementById('partnerBTM').value = '112233';
        document.getElementById('partnerId').value = '42';
        document.getElementById('partnerContactno').value = '0123456';
        document.getElementById('partnerContactemail').value = 'john@example.com';

        initializePartnerLookup();

        const nameInput = document.getElementById('partner');
        const btmInput = document.getElementById('partnerBTM');

        // Focus and blur name without change
        nameInput.focus();
        nameInput.dispatchEvent(new Event('focus'));
        nameInput.blur();
        nameInput.dispatchEvent(new Event('blur'));

        expect(nameInput.value).toBe('John Doe');
        expect(document.getElementById('partnerId').value).toBe('42');

        // Focus and blur BTM without change
        btmInput.focus();
        btmInput.dispatchEvent(new Event('focus'));
        btmInput.blur();
        btmInput.dispatchEvent(new Event('blur'));

        expect(btmInput.value).toBe('112233');
        expect(document.getElementById('partnerId').value).toBe('42');
        expect(nameInput.value).toBe('John Doe');

        nameInput._autocompleteController?.destroy();
        btmInput._autocompleteController?.destroy();
    });

    test('initializes partner BTM autocomplete and cross-field populates name and details', async () => {
        const dummyPlayers = [
            {
                value: '998877',
                name: 'Kyle Reese',
                playerId: '404',
                contactno: '07999888777',
                user_email: 'kyle@example.com',
                btm: '998877'
            }
        ];
        getPlayerDetailsSpy.mockResolvedValue(dummyPlayers);

        initializePartnerLookup();

        const btmInput = document.getElementById('partnerBTM');
        const nameInput = document.getElementById('partner');

        btmInput.value = '99';
        btmInput.dispatchEvent(new Event('input'));

        await Promise.resolve();
        await Promise.resolve();

        expect(getPlayerDetailsSpy).toHaveBeenCalledWith(
            'btm',
            '99',
            null,
            '#partnerFeedback',
            null,
            expect.any(AbortSignal)
        );

        const menu = document.getElementById('partnerBTM-dropdown');
        expect(menu).not.toBeNull();
        expect(menu.classList.contains('show')).toBe(true);

        // Select the item
        menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));

        expect(btmInput.value).toBe('998877');
        expect(nameInput.value).toBe('Kyle Reese');
        expect(document.getElementById('partnerId').value).toBe('404');
        expect(document.getElementById('partnerContactno').value).toBe('07999888777');
        expect(document.getElementById('partnerContactemail').value).toBe('kyle@example.com');

        // Tabbing through partner name afterwards does not clear
        nameInput.focus();
        nameInput.dispatchEvent(new Event('focus'));
        nameInput.blur();
        nameInput.dispatchEvent(new Event('blur'));

        expect(document.getElementById('partnerId').value).toBe('404');
        expect(nameInput.value).toBe('Kyle Reese');
        expect(btmInput.value).toBe('998877');

        nameInput._autocompleteController?.destroy();
        btmInput._autocompleteController?.destroy();
    });

    test('clears partner fields on blur when user types an unselected value into name input', async () => {
        initializePartnerLookup();

        const nameInput = document.getElementById('partner');
        const btmInput = document.getElementById('partnerBTM');

        // Preset initial values
        nameInput.value = 'Old Partner';
        btmInput.value = '123456';
        document.getElementById('partnerId').value = '100';
        document.getElementById('partnerContactno').value = '123';
        document.getElementById('partnerContactemail').value = 'old@test.com';

        // Focus, edit text without selecting
        nameInput.focus();
        nameInput.dispatchEvent(new Event('focus'));
        nameInput.value = 'Random New Unknown';
        nameInput.blur();
        nameInput.dispatchEvent(new Event('blur'));

        expect(nameInput.value).toBe('');
        expect(btmInput.value).toBe('');
        expect(document.getElementById('partnerId').value).toBe('');
        expect(document.getElementById('partnerContactno').value).toBe('');
        expect(document.getElementById('partnerContactemail').value).toBe('');

        nameInput._autocompleteController?.destroy();
        btmInput._autocompleteController?.destroy();
    });

    test('clears partner fields on blur when user types an unselected value into BTM input', async () => {
        initializePartnerLookup();

        const nameInput = document.getElementById('partner');
        const btmInput = document.getElementById('partnerBTM');

        // Preset initial values
        nameInput.value = 'Old Partner';
        btmInput.value = '123456';
        document.getElementById('partnerId').value = '100';

        // Focus BTM, edit text without selecting
        btmInput.focus();
        btmInput.dispatchEvent(new Event('focus'));
        btmInput.value = '000000';
        btmInput.blur();
        btmInput.dispatchEvent(new Event('blur'));

        expect(btmInput.value).toBe('');
        expect(nameInput.value).toBe('');
        expect(document.getElementById('partnerId').value).toBe('');

        nameInput._autocompleteController?.destroy();
        btmInput._autocompleteController?.destroy();
    });

    test('handles selection when value is string "null"', async () => {
        getPlayerDetailsSpy.mockResolvedValue([
            {
                value: 'null',
                playerId: '303',
                contactno: '',
                user_email: '',
                btm: ''
            }
        ]);

        initializePartnerLookup();

        const input = document.getElementById('partner');
        input.value = 'Nu';
        input.dispatchEvent(new Event('input'));
        await Promise.resolve();
        await Promise.resolve();

        const menu = document.getElementById('partner-dropdown');
        menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));

        expect(input.value).toBe('');
        expect(document.getElementById('partnerId').value).toBe('303');

        input._autocompleteController?.destroy();
        document.getElementById('partnerBTM')._autocompleteController?.destroy();
    });

    test('supports passing a specific context container', async () => {
        const container = document.getElementById('modal-container');
        initializePartnerLookup(container);

        const nameInput = document.getElementById('partner');
        expect(nameInput.getAttribute('role')).toBe('combobox');
        nameInput._autocompleteController?.destroy();
        document.getElementById('partnerBTM')._autocompleteController?.destroy();
    });

    test('supports backward compatibility with #partnerName input if present', async () => {
        // Add a hidden or text #partnerName field alongside #partner
        const legacyField = document.createElement('input');
        legacyField.type = 'hidden';
        legacyField.id = 'partnerName';
        document.getElementById('team-partner').appendChild(legacyField);

        getPlayerDetailsSpy.mockResolvedValue([
            {
                value: 'Legacy Player',
                playerId: '707',
                contactno: '',
                user_email: '',
                btm: '554433'
            }
        ]);

        initializePartnerLookup();

        const input = document.getElementById('partner');
        input.value = 'Leg';
        input.dispatchEvent(new Event('input'));
        await Promise.resolve();
        await Promise.resolve();

        const menu = document.getElementById('partner-dropdown');
        menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));

        expect(input.value).toBe('Legacy Player');
        expect(legacyField.value).toBe('Legacy Player');
        expect(document.getElementById('partnerId').value).toBe('707');

        input._autocompleteController?.destroy();
        document.getElementById('partnerBTM')._autocompleteController?.destroy();
    });
});
