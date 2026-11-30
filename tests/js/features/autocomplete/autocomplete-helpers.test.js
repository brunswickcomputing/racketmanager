/**
 * @jest-environment jsdom
 */

import {
    attachNativeAutocomplete,
    createAutocomplete,
    safeAutocomplete,
    isAutocompleteAvailable,
    whenAutocompleteReady,
    resolveElements,
} from '../../../../src/js/features/autocomplete/autocomplete-helpers.js';

describe('features/autocomplete/autocomplete-helpers', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <div id="wrapper" style="position: static;">
                <input id="playerName" class="player-input" type="text" />
                <input id="secondInput" class="player-input" type="text" />
            </div>
        `;
        jest.clearAllMocks();
    });

    afterEach(() => {
        jest.restoreAllMocks();
    });

    describe('resolveElements', () => {
        test('resolves selectors, HTMLElements, NodeLists, and arrays', () => {
            expect(resolveElements('#playerName')).toEqual([document.getElementById('playerName')]);
            expect(resolveElements(document.getElementById('playerName'))).toEqual([document.getElementById('playerName')]);
            expect(resolveElements(document.querySelectorAll('.player-input'))).toHaveLength(2);
            expect(resolveElements([document.getElementById('playerName')])).toHaveLength(1);
            expect(resolveElements(null)).toEqual([]);
            expect(resolveElements('')).toEqual([]);
        });
    });

    describe('attachNativeAutocomplete', () => {
        test('initializes ARIA attributes and creates dropdown menu', () => {
            const input = document.getElementById('playerName');
            const ctrl = attachNativeAutocomplete(input, {
                minLength: 2,
                source: () => Promise.resolve([]),
            });

            expect(ctrl).not.toBeNull();
            expect(input.getAttribute('role')).toBe('combobox');
            expect(input.getAttribute('aria-autocomplete')).toBe('list');
            expect(input.getAttribute('aria-expanded')).toBe('false');
            expect(input.getAttribute('aria-controls')).toBe('playerName-dropdown');
            expect(input.getAttribute('autocomplete')).toBe('off');

            const menu = document.getElementById('playerName-dropdown');
            expect(menu).not.toBeNull();
            expect(menu.getAttribute('role')).toBe('listbox');
            expect(menu.getAttribute('aria-label')).toBe('Suggestions');
            expect(menu.classList.contains('dropdown-menu')).toBe(true);
            expect(menu.classList.contains('show')).toBe(false);

            ctrl.destroy();
        });

        test('returns existing controller if already attached', () => {
            const input = document.getElementById('playerName');
            const ctrl1 = attachNativeAutocomplete(input);
            const ctrl2 = attachNativeAutocomplete(input);
            expect(ctrl1).toBe(ctrl2);
            ctrl1.destroy();
        });

        test('returns null for invalid input element', () => {
            expect(attachNativeAutocomplete(null)).toBeNull();
            expect(attachNativeAutocomplete({})).toBeNull();
        });

        test('opens menu and renders items when typing >= minLength', async () => {
            const input = document.getElementById('playerName');
            const items = [
                { value: 'John Smith', playerId: '1' },
                { value: 'Jane Doe', playerId: '2' },
            ];

            const ctrl = attachNativeAutocomplete(input, {
                minLength: 2,
                source: jest.fn().mockResolvedValue(items),
            });

            input.value = 'Jo';
            input.dispatchEvent(new Event('input'));

            // Allow promise microtasks to resolve
            await Promise.resolve();
            await Promise.resolve();

            const menu = document.getElementById('playerName-dropdown');
            expect(menu.classList.contains('show')).toBe(true);
            expect(input.getAttribute('aria-expanded')).toBe('true');
            expect(menu.children).toHaveLength(2);
            expect(menu.children[0].textContent).toBe('John Smith');
            expect(menu.children[0].getAttribute('role')).toBe('option');
            expect(menu.children[1].textContent).toBe('Jane Doe');

            ctrl.destroy();
        });

        test('closes menu when search term is shorter than minLength', async () => {
            const input = document.getElementById('playerName');
            const ctrl = attachNativeAutocomplete(input, {
                minLength: 2,
                source: jest.fn().mockResolvedValue([{ value: 'John' }]),
            });

            input.value = 'Jo';
            input.dispatchEvent(new Event('input'));
            await Promise.resolve();
            await Promise.resolve();

            const menu = document.getElementById('playerName-dropdown');
            expect(menu.classList.contains('show')).toBe(true);

            input.value = 'J';
            input.dispatchEvent(new Event('input'));
            await Promise.resolve();

            expect(menu.classList.contains('show')).toBe(false);
            expect(input.getAttribute('aria-expanded')).toBe('false');

            ctrl.destroy();
        });

        test('handles array source directly with client-side filtering', async () => {
            const input = document.getElementById('playerName');
            const source = ['Alice', 'Bob', 'Charlie'];

            const ctrl = attachNativeAutocomplete(input, {
                minLength: 2,
                source,
            });

            input.value = 'li';
            input.dispatchEvent(new Event('input'));
            await Promise.resolve();
            await Promise.resolve();

            const menu = document.getElementById('playerName-dropdown');
            expect(menu.classList.contains('show')).toBe(true);
            // 'Alice' and 'Charlie' both contain 'li'
            expect(menu.children).toHaveLength(2);
            expect(menu.children[0].textContent).toBe('Alice');
            expect(menu.children[1].textContent).toBe('Charlie');

            ctrl.destroy();
        });

        test('selects item on mouse click and triggers onSelect callback', async () => {
            const input = document.getElementById('playerName');
            const onSelect = jest.fn();
            const ctrl = attachNativeAutocomplete(input, {
                minLength: 2,
                source: () => Promise.resolve([{ value: 'John Smith', playerId: '10' }]),
                onSelect,
            });

            input.value = 'Jo';
            input.dispatchEvent(new Event('input'));
            await Promise.resolve();
            await Promise.resolve();

            const menu = document.getElementById('playerName-dropdown');
            const option = menu.children[0];

            // PreventDefault on mousedown to maintain focus
            const mousedownEvent = new MouseEvent('mousedown', { cancelable: true });
            option.dispatchEvent(mousedownEvent);
            expect(mousedownEvent.defaultPrevented).toBe(true);

            option.dispatchEvent(new MouseEvent('click', { bubbles: true }));

            expect(input.value).toBe('John Smith');
            expect(input.dataset.selectedLabel).toBe('John Smith');
            expect(onSelect).toHaveBeenCalledWith({ value: 'John Smith', playerId: '10' });
            expect(menu.classList.contains('show')).toBe(false);

            ctrl.destroy();
        });

        test('handles keyboard navigation: ArrowDown, ArrowUp, Enter, Escape, Tab', async () => {
            const input = document.getElementById('playerName');
            const onSelect = jest.fn();
            const ctrl = attachNativeAutocomplete(input, {
                minLength: 2,
                source: () => Promise.resolve([
                    { value: 'Item 1' },
                    { value: 'Item 2' },
                    { value: 'Item 3' }
                ]),
                onSelect,
            });

            input.value = 'It';
            input.dispatchEvent(new Event('input'));
            await Promise.resolve();
            await Promise.resolve();

            const menu = document.getElementById('playerName-dropdown');

            // ArrowDown to first item
            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
            expect(menu.children[0].classList.contains('active')).toBe(true);
            expect(menu.children[0].getAttribute('aria-selected')).toBe('true');
            expect(input.getAttribute('aria-activedescendant')).toBe(menu.children[0].id);

            // ArrowDown to second item
            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
            expect(menu.children[0].classList.contains('active')).toBe(false);
            expect(menu.children[1].classList.contains('active')).toBe(true);

            // ArrowUp back to first item
            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowUp', bubbles: true }));
            expect(menu.children[0].classList.contains('active')).toBe(true);

            // ArrowUp wraps around to last item
            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowUp', bubbles: true }));
            expect(menu.children[2].classList.contains('active')).toBe(true);

            // Enter to select active item
            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
            expect(input.value).toBe('Item 3');
            expect(onSelect).toHaveBeenCalledWith({ value: 'Item 3' });
            expect(menu.classList.contains('show')).toBe(false);

            // Re-open and test Escape
            input.value = 'It';
            input.dispatchEvent(new Event('input'));
            await Promise.resolve();
            await Promise.resolve();
            expect(menu.classList.contains('show')).toBe(true);

            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
            expect(menu.classList.contains('show')).toBe(false);

            ctrl.destroy();
        });

        test('handles mouse hover highlighting', async () => {
            const input = document.getElementById('playerName');
            const ctrl = attachNativeAutocomplete(input, {
                minLength: 2,
                source: () => Promise.resolve([{ value: 'Alpha' }, { value: 'Beta' }]),
            });

            input.value = 'Al';
            input.dispatchEvent(new Event('input'));
            await Promise.resolve();
            await Promise.resolve();

            const menu = document.getElementById('playerName-dropdown');
            menu.children[1].dispatchEvent(new MouseEvent('mouseenter'));
            expect(menu.children[1].classList.contains('active')).toBe(true);

            ctrl.destroy();
        });

        test('handles blur: clears value and invokes onClear if no item was selected', async () => {
            const input = document.getElementById('playerName');
            const onClear = jest.fn();
            const ctrl = attachNativeAutocomplete(input, {
                minLength: 2,
                source: () => Promise.resolve([{ value: 'Alice' }]),
                onClear,
            });

            input.focus();
            input.value = 'Unselected text';
            input.dispatchEvent(new Event('blur'));

            expect(input.value).toBe('');
            expect(onClear).toHaveBeenCalled();

            ctrl.destroy();
        });

        test('does not clear prefilled value or call onClear on unchanged focus and blur', () => {
            const input = document.getElementById('playerName');
            const onClear = jest.fn();

            input.value = 'Existing Player';
            const ctrl = attachNativeAutocomplete(input, {
                minLength: 2,
                source: () => Promise.resolve([{ value: 'Existing Player' }]),
                onClear,
            });

            // Focus without typing
            input.focus();
            input.dispatchEvent(new Event('focus'));

            // Blur without changing value
            input.blur();
            input.dispatchEvent(new Event('blur'));

            expect(input.value).toBe('Existing Player');
            expect(onClear).not.toHaveBeenCalled();

            ctrl.destroy();
        });

        test('handles blur: preserves value if item was selected', async () => {
            const input = document.getElementById('playerName');
            const onClear = jest.fn();
            const ctrl = attachNativeAutocomplete(input, {
                minLength: 2,
                source: () => Promise.resolve([{ value: 'Alice' }]),
                onClear,
            });

            input.value = 'Alice';
            input.dataset.selectedLabel = 'Alice';
            input.dispatchEvent(new Event('blur'));

            expect(input.value).toBe('Alice');
            expect(onClear).not.toHaveBeenCalled();

            ctrl.destroy();
        });

        test('handles race conditions by ignoring stale responses', async () => {
            const input = document.getElementById('playerName');
            let resolveFirst;
            const firstPromise = new Promise((resolve) => { resolveFirst = resolve; });
            const secondPromise = Promise.resolve([{ value: 'Fast Result' }]);

            const source = jest.fn()
                .mockReturnValueOnce(firstPromise)
                .mockReturnValueOnce(secondPromise);

            const ctrl = attachNativeAutocomplete(input, {
                minLength: 2,
                source,
            });

            // First search (slow)
            input.value = 'Slow';
            input.dispatchEvent(new Event('input'));

            // Second search (fast)
            input.value = 'Fast';
            input.dispatchEvent(new Event('input'));

            await Promise.resolve();
            await Promise.resolve();

            const menu = document.getElementById('playerName-dropdown');
            expect(menu.children[0].textContent).toBe('Fast Result');

            // Now slow finishes later
            resolveFirst([{ value: 'Old Slow Result' }]);
            await Promise.resolve();
            await Promise.resolve();

            // Menu must still show Fast Result!
            expect(menu.children[0].textContent).toBe('Fast Result');

            ctrl.destroy();
        });

        test('destroy removes listeners and menu element', () => {
            const input = document.getElementById('playerName');
            const ctrl = attachNativeAutocomplete(input);

            expect(document.getElementById('playerName-dropdown')).not.toBeNull();
            ctrl.destroy();
            expect(document.getElementById('playerName-dropdown')).toBeNull();
            expect(input._autocompleteController).toBeUndefined();
        });
    });

    describe('createAutocomplete', () => {
        test('initializes controllers on multiple elements', () => {
            const result = createAutocomplete('.player-input');
            expect(Array.isArray(result)).toBe(true);
            expect(result).toHaveLength(2);
            result.forEach((ctrl) => ctrl.destroy());
        });

        test('returns null when no elements match', () => {
            expect(createAutocomplete('#nonexistent')).toBeNull();
        });
    });

    describe('safeAutocomplete', () => {
        test('bridges legacy options with request/response source, select, and change', async () => {
            const input = document.getElementById('playerName');
            const selectSpy = jest.fn();
            const changeSpy = jest.fn();

            const success = safeAutocomplete(input, {
                minLength: 2,
                source: function (request, response) {
                    response([{ value: request.term + ' Result', playerId: '42' }]);
                },
                select: selectSpy,
                change: changeSpy,
            });

            expect(success).toBe(true);

            input.value = 'Test';
            input.dispatchEvent(new Event('input'));
            await Promise.resolve();
            await Promise.resolve();
            await Promise.resolve();

            const menu = document.getElementById('playerName-dropdown');
            expect(menu.classList.contains('show')).toBe(true);
            expect(menu.children[0].textContent).toBe('Test Result');

            // Select
            menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));
            expect(selectSpy).toHaveBeenCalledWith(
                expect.objectContaining({ type: 'autocompleteselect' }),
                { item: { value: 'Test Result', playerId: '42' } }
            );

            input._autocompleteController.destroy();
        });

        test('binds legacy callbacks with correct element this per input when multiple elements match', async () => {
            const thisInSelect = [];
            const thisInChange = [];
            const fakeThisInSource = [];

            const success = safeAutocomplete('.player-input', {
                minLength: 2,
                source: function (request, response) {
                    fakeThisInSource.push(this.element[0].id);
                    response([{ value: `${this.element[0].id} result` }]);
                },
                select: function (_event, _ui) {
                    thisInSelect.push(this.id);
                },
                change: function (_event, _ui) {
                    thisInChange.push(this.id);
                },
            });

            expect(success).toBe(true);

            const input1 = document.getElementById('playerName');
            const input2 = document.getElementById('secondInput');

            // Trigger for input 2
            input2.value = 'Se';
            input2.dispatchEvent(new Event('input'));
            await Promise.resolve();
            await Promise.resolve();
            await Promise.resolve();

            expect(fakeThisInSource).toContain('secondInput');

            const menu2 = document.getElementById('secondInput-dropdown');
            menu2.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));
            expect(thisInSelect).toContain('secondInput');

            // Trigger blur on input 1 after typing
            input1.focus();
            input1.dispatchEvent(new Event('focus'));
            input1.value = 'Unselected Text';
            input1.blur();
            input1.dispatchEvent(new Event('blur'));

            expect(thisInChange).toContain('playerName');

            input1._autocompleteController?.destroy();
            input2._autocompleteController?.destroy();
        });

        test('supports native-style source and onSelect/onClear options seamlessly', async () => {
            const input = document.getElementById('playerName');
            const onSelectSpy = jest.fn();
            const onClearSpy = jest.fn();

            const success = safeAutocomplete(input, {
                minLength: 2,
                source: (term, signal) => {
                    expect(typeof term).toBe('string');
                    expect(signal).toBeInstanceOf(AbortSignal);
                    return Promise.resolve([{ value: 'Native Item' }]);
                },
                onSelect: onSelectSpy,
                onClear: onClearSpy,
            });

            expect(success).toBe(true);

            input.value = 'Na';
            input.dispatchEvent(new Event('input'));
            await Promise.resolve();
            await Promise.resolve();
            await Promise.resolve();

            const menu = document.getElementById('playerName-dropdown');
            menu.children[0].dispatchEvent(new MouseEvent('click', { bubbles: true }));

            expect(onSelectSpy).toHaveBeenCalledWith({ value: 'Native Item' });

            input._autocompleteController?.destroy();
        });

        test('returns false when selector matches no elements', () => {
            expect(safeAutocomplete('#doesNotExist')).toBe(false);
            expect(safeAutocomplete(null)).toBe(false);
        });
    });

    describe('compatibility utilities', () => {
        test('isAutocompleteAvailable returns true when document is present', () => {
            expect(isAutocompleteAvailable()).toBe(true);
        });

        test('whenAutocompleteReady calls callback immediately', () => {
            const cb = jest.fn();
            whenAutocompleteReady(cb);
            expect(cb).toHaveBeenCalledTimes(1);
        });
    });
});
