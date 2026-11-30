/**
 * @jest-environment jsdom
 */

import { initializeCaptainLookup } from '../../../../src/js/features/autocomplete/captain-lookup.js';
import { initializeMatchSecretaryLookup } from '../../../../src/js/features/autocomplete/match-secretary-lookup.js';
import { initializeUserLookup } from '../../../../src/js/features/autocomplete/user-lookup.js';
import * as playerUtils from '../../../../src/js/utils/player-utils.js';

describe('features/autocomplete/lookup-consumers', () => {
    let getPlayerDetailsSpy;

    beforeEach(() => {
        document.body.innerHTML = `
            <div id="wrapper">
                <!-- Captain lookup fixture -->
                <input id="clubId" value="77" />
                <input id="club_id" value="88" />
                <div id="updateTeamResponse1" style="display: none;"></div>
                <input id="captain1" class="teamcaptain" type="text" />
                <input id="captainId1" type="hidden" />
                <input id="contactno1" type="hidden" />
                <input id="contactemail1" type="hidden" />

                <!-- Match secretary fixture -->
                <div id="secretaryFeedback" style="display: none;"></div>
                <input id="matchSecretaryName" type="text" />
                <input id="matchSecretary" type="hidden" />
                <input id="matchSecretaryId" type="hidden" />
                <input id="matchSecretaryContactNo" type="hidden" />
                <input id="matchSecretaryEmail" type="hidden" />

                <!-- User lookup fixture -->
                <div id="userFeedback" style="display: none;"></div>
                <input id="userInput" class="user-lookup" type="text" />
                <input id="userName" type="hidden" />
                <input id="userId" type="hidden" />
                <input id="userContactno" type="hidden" />
                <input id="userEmail" type="hidden" />
            </div>
        `;
        getPlayerDetailsSpy = jest.spyOn(playerUtils, 'getPlayerDetails');
    });

    afterEach(() => {
        jest.restoreAllMocks();
    });

    describe('initializeCaptainLookup', () => {
        test('initializes captain autocomplete and populates captain fields on selection', async () => {
            getPlayerDetailsSpy.mockResolvedValue([
                {
                    value: 'Captain Kirk',
                    playerId: '1701',
                    contactno: '0123456789',
                    user_email: 'kirk@enterprise.org'
                }
            ]);

            initializeCaptainLookup();

            const input = document.getElementById('captain1');
            input.value = 'Ki';
            input.dispatchEvent(new Event('input'));

            await Promise.resolve();
            await Promise.resolve();

            expect(getPlayerDetailsSpy).toHaveBeenCalledWith(
                'name',
                'Ki',
                '77',
                '#updateTeamResponse1',
                null,
                expect.any(AbortSignal)
            );

            const menu = document.getElementById('captain1-dropdown');
            expect(menu).not.toBeNull();
            menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));

            expect(input.value).toBe('Captain Kirk');
            expect(document.getElementById('captainId1').value).toBe('1701');
            expect(document.getElementById('contactno1').value).toBe('0123456789');
            expect(document.getElementById('contactemail1').value).toBe('kirk@enterprise.org');

            input._autocompleteController?.destroy();
        });

        test('clears captain fields on blur when unselected', () => {
            initializeCaptainLookup();

            const input = document.getElementById('captain1');
            document.getElementById('captainId1').value = '1701';
            document.getElementById('contactno1').value = '0123456789';
            document.getElementById('contactemail1').value = 'kirk@enterprise.org';

            input.focus();
            input.value = 'Random';
            input.dispatchEvent(new Event('blur'));

            expect(input.value).toBe('');
            expect(document.getElementById('captainId1').value).toBe('');
            expect(document.getElementById('contactno1').value).toBe('');
            expect(document.getElementById('contactemail1').value).toBe('');

            input._autocompleteController?.destroy();
        });
    });

    describe('initializeMatchSecretaryLookup', () => {
        test('initializes match secretary autocomplete and populates fields on selection', async () => {
            getPlayerDetailsSpy.mockResolvedValue([
                {
                    value: 'Spock Vulcan',
                    playerId: '1702',
                    contactno: '0987654321',
                    user_email: 'spock@enterprise.org'
                }
            ]);

            initializeMatchSecretaryLookup();

            const input = document.getElementById('matchSecretaryName');
            input.value = 'Sp';
            input.dispatchEvent(new Event('input'));

            await Promise.resolve();
            await Promise.resolve();

            expect(getPlayerDetailsSpy).toHaveBeenCalledWith(
                'name',
                'Sp',
                '88',
                '#secretaryFeedback',
                null,
                expect.any(AbortSignal)
            );

            const menu = document.getElementById('matchSecretaryName-dropdown');
            expect(menu).not.toBeNull();
            menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));

            expect(input.value).toBe('Spock Vulcan');
            expect(document.getElementById('matchSecretary').value).toBe('Spock Vulcan');
            expect(document.getElementById('matchSecretaryId').value).toBe('1702');
            expect(document.getElementById('matchSecretaryContactNo').value).toBe('0987654321');
            expect(document.getElementById('matchSecretaryEmail').value).toBe('spock@enterprise.org');

            input._autocompleteController?.destroy();
        });

        test('clears secretary fields on blur when unselected', () => {
            initializeMatchSecretaryLookup();

            const input = document.getElementById('matchSecretaryName');
            document.getElementById('matchSecretary').value = 'Spock';
            document.getElementById('matchSecretaryId').value = '1702';
            document.getElementById('matchSecretaryContactNo').value = '0987654321';
            document.getElementById('matchSecretaryEmail').value = 'spock@enterprise.org';

            input.focus();
            input.value = 'Different';
            input.dispatchEvent(new Event('blur'));

            expect(input.value).toBe('');
            expect(document.getElementById('matchSecretary').value).toBe('');
            expect(document.getElementById('matchSecretaryId').value).toBe('');
            expect(document.getElementById('matchSecretaryContactNo').value).toBe('');
            expect(document.getElementById('matchSecretaryEmail').value).toBe('');

            input._autocompleteController?.destroy();
        });
    });

    describe('initializeUserLookup', () => {
        test('initializes user autocomplete and populates fields on selection', async () => {
            getPlayerDetailsSpy.mockResolvedValue([
                {
                    value: 'Leonard McCoy',
                    playerId: '1703',
                    contactno: '0111222333',
                    user_email: 'bones@enterprise.org'
                }
            ]);

            initializeUserLookup();

            const input = document.getElementById('userInput');
            input.value = 'Le';
            input.dispatchEvent(new Event('input'));

            await Promise.resolve();
            await Promise.resolve();

            expect(getPlayerDetailsSpy).toHaveBeenCalledWith(
                'name',
                'Le',
                '77',
                '#userFeedback',
                null,
                expect.any(AbortSignal)
            );

            const menu = document.getElementById('userInput-dropdown');
            expect(menu).not.toBeNull();
            menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));

            expect(input.value).toBe('Leonard McCoy');
            expect(document.getElementById('userName').value).toBe('Leonard McCoy');
            expect(document.getElementById('userId').value).toBe('1703');
            expect(document.getElementById('userContactno').value).toBe('0111222333');
            expect(document.getElementById('userEmail').value).toBe('bones@enterprise.org');

            input._autocompleteController?.destroy();
        });

        test('clears user fields on blur when unselected', () => {
            initializeUserLookup();

            const input = document.getElementById('userInput');
            document.getElementById('userName').value = 'Bones';
            document.getElementById('userId').value = '1703';
            document.getElementById('userContactno').value = '0111222333';
            document.getElementById('userEmail').value = 'bones@enterprise.org';

            input.focus();
            input.value = 'Unknown';
            input.dispatchEvent(new Event('blur'));

            expect(input.value).toBe('');
            expect(document.getElementById('userName').value).toBe('');
            expect(document.getElementById('userId').value).toBe('');
            expect(document.getElementById('userContactno').value).toBe('');
            expect(document.getElementById('userEmail').value).toBe('');

            input._autocompleteController?.destroy();
        });
    });
});
