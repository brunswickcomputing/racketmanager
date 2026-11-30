/**
 * @jest-environment jsdom
 */

import { jest } from '@jest/globals';

jest.mock('../../../../src/js/utils/dom-utils.js', () => ({
    handleCheckboxConditional: jest.fn(),
}));

import { initializeAcceptanceCheckbox } from '../../../../src/js/features/forms/acceptance-checkbox.js';
import { initializeCheckboxConditionals } from '../../../../src/js/features/forms/checkbox-conditionals.js';
import { initializePasswordToggle } from '../../../../src/js/features/forms/password-toggle.js';
import { handleCheckboxConditional } from '../../../../src/js/utils/dom-utils.js';

describe('features/forms handlers', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
    });

    describe('acceptance-checkbox', () => {
        test('initializes by unchecking checkbox and hiding submit button', () => {
            document.body.innerHTML = `
                <input type="checkbox" id="acceptance" checked />
                <button id="entrySubmit" style="display: block;">Submit</button>
            `;

            initializeAcceptanceCheckbox();

            const checkbox = document.getElementById('acceptance');
            const submitBtn = document.getElementById('entrySubmit');
            expect(checkbox.checked).toBe(false);
            expect(submitBtn.style.display).toBe('none');
        });

        test('toggles submit button visibility on acceptance change and verifies idempotency', () => {
            document.body.innerHTML = `
                <input type="checkbox" id="acceptance" />
                <button id="entrySubmit" style="display: none;">Submit</button>
            `;

            initializeAcceptanceCheckbox();
            initializeAcceptanceCheckbox(); // Double init check

            const checkbox = document.getElementById('acceptance');
            const submitBtn = document.getElementById('entrySubmit');

            checkbox.checked = true;
            checkbox.dispatchEvent(new Event('change', { bubbles: true }));
            expect(submitBtn.style.display).toBe('');

            checkbox.checked = false;
            checkbox.dispatchEvent(new Event('change', { bubbles: true }));
            expect(submitBtn.style.display).toBe('none');
        });
    });

    describe('checkbox-conditionals', () => {
        test('invokes handleCheckboxConditional when .noModal checkbox is clicked', () => {
            document.body.innerHTML = `
                <input type="checkbox" class="noModal" id="chk1" />
                <input type="checkbox" id="chkOther" />
            `;

            initializeCheckboxConditionals();
            initializeCheckboxConditionals(); // Idempotency check

            const chk1 = document.getElementById('chk1');
            chk1.click();

            expect(handleCheckboxConditional).toHaveBeenCalledTimes(1);
            expect(handleCheckboxConditional).toHaveBeenCalledWith(chk1);

            const chkOther = document.getElementById('chkOther');
            chkOther.click();

            expect(handleCheckboxConditional).toHaveBeenCalledTimes(1);
        });
    });

    describe('password-toggle', () => {
        test('toggles password input between text and password on mouseover and mouseout', () => {
            document.body.innerHTML = `
                <div class="input-group">
                    <input type="password" class="password" value="secret" />
                    <span class="passwordShow"><i class="icon"></i></span>
                </div>
            `;

            initializePasswordToggle();
            initializePasswordToggle(); // Idempotency check

            const toggle = document.querySelector('.passwordShow');
            const icon = document.querySelector('.icon');
            const input = document.querySelector('.password');

            // Mouse over the icon inside .passwordShow
            icon.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
            expect(input.getAttribute('type')).toBe('text');

            // Mouse out to an external element
            const outsideEl = document.createElement('div');
            document.body.appendChild(outsideEl);
            toggle.dispatchEvent(new MouseEvent('mouseout', {
                bubbles: true,
                relatedTarget: outsideEl
            }));
            expect(input.getAttribute('type')).toBe('password');
        });

        test('ignores mouseout when relatedTarget remains inside .passwordShow', () => {
            document.body.innerHTML = `
                <div class="input-group">
                    <input type="text" class="password" value="secret" />
                    <span class="passwordShow"><i class="icon"></i></span>
                </div>
            `;

            initializePasswordToggle();

            const toggle = document.querySelector('.passwordShow');
            const icon = document.querySelector('.icon');
            const input = document.querySelector('.password');

            toggle.dispatchEvent(new MouseEvent('mouseout', {
                bubbles: true,
                relatedTarget: icon
            }));

            expect(input.getAttribute('type')).toBe('text');
        });
    });
});
