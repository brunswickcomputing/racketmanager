/**
 * Accessible Native Autocomplete controller and helpers.
 * Replaces jQuery UI Autocomplete with a lightweight, accessible native controller.
 *
 * @module features/autocomplete/autocomplete-helpers
 */

/**
 * Resolve target to an array of HTMLElements.
 *
 * @param {string|HTMLElement|NodeList|Array|object} target
 * @returns {HTMLElement[]}
 */
export function resolveElements(target) {
    if (!target) {return [];}
    if (typeof target === 'string') {
        if (typeof document === 'undefined') {return [];}
        return Array.from(document.querySelectorAll(target));
    }
    if (target instanceof HTMLElement) {
        return [target];
    }
    if (Array.isArray(target) || (typeof NodeList !== 'undefined' && target instanceof NodeList)) {
        return Array.from(target).filter((el) => el instanceof HTMLElement);
    }
    // jQuery or jQuery-like collection with length and indexed elements
    if (typeof target === 'object' && typeof target.length === 'number') {
        const arr = [];
        for (const element of target) {
            if (element instanceof HTMLElement) {
                arr.push(element);
            }
        }
        return arr;
    }
    return [];
}

/**
 * Destroy any active autocomplete controllers inside a container to prevent memory leaks and dangling listeners.
 *
 * @param {HTMLElement|Element|Document} container
 */
export function destroyAutocompletesInContainer(container) {
    if (!container || typeof container.querySelectorAll !== 'function') {return;}
    const inputs = container.querySelectorAll('input');
    inputs.forEach((input) => {
        if (input._autocompleteController && typeof input._autocompleteController.destroy === 'function') {
            input._autocompleteController.destroy();
        }
    });
}

/**
 * Attach an accessible native dropdown autocomplete to an input element.
 *
 * @param {HTMLInputElement} input
 * @param {object} options
 * @param {number} [options.minLength=2] - Minimum characters before triggering search
 * @param {Function} options.source - (term, signal) => Promise<Array> or Array
 * @param {Function} [options.onSelect] - (item) => void
 * @param {Function} [options.onClear] - () => void
 * @param {Function} [options.renderItem] - (item, li) => void
 * @returns {object|null} Autocomplete controller or null
 */
export function attachNativeAutocomplete(input, {
    minLength = 2,
    source,
    onSelect,
    onClear,
    renderItem,
} = {}) {
    if (!input || typeof input.addEventListener !== 'function') {return null;}

    if (input._autocompleteController) {
        return input._autocompleteController;
    }

    if (input.parentElement) {
        const parent = input.parentElement;
        const currentPos = (typeof window !== 'undefined' && typeof window.getComputedStyle === 'function')
            ? window.getComputedStyle(parent)?.position
            : parent.style.position;
        if (!currentPos || currentPos === 'static') {
            parent.style.position = 'relative';
        }
    }

    const dropdownId = `${input.id || 'autocomplete'}-dropdown`;
    let menu = document.getElementById(dropdownId);
    if (!menu) {
        menu = document.createElement('ul');
        menu.id = dropdownId;
        menu.className = 'dropdown-menu racketmanager-autocomplete-menu';
        menu.setAttribute('role', 'listbox');
        menu.setAttribute('aria-label', 'Suggestions');
        menu.style.position = 'absolute';
        menu.style.top = '100%';
        menu.style.left = '0';
        menu.style.zIndex = '1050';
        menu.style.maxHeight = '250px';
        menu.style.overflowY = 'auto';
        menu.style.width = '100%';
        input.after(menu);
    }

    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', dropdownId);
    input.setAttribute('autocomplete', 'off');

    let currentItems = [];
    let activeIndex = -1;
    let requestId = 0;
    let abortController = null;
    let valueOnFocus = input.value;
    if (input.value && !input.dataset.selectedLabel) {
        input.dataset.selectedLabel = input.value;
    }

    function abortPending() {
        requestId++;
        if (abortController) {
            abortController.abort();
            abortController = null;
        }
    }

    function closeMenu() {
        menu.classList.remove('show');
        input.setAttribute('aria-expanded', 'false');
        highlightItem(-1);
        currentItems = [];
    }

    function highlightItem(index) {
        if (activeIndex >= 0 && currentItems[activeIndex]) {
            const prevEl = menu.children[activeIndex];
            if (prevEl) {
                prevEl.classList.remove('active');
                prevEl.removeAttribute('aria-selected');
            }
        }
        activeIndex = index;
        if (activeIndex >= 0 && currentItems[activeIndex]) {
            const nextEl = menu.children[activeIndex];
            if (nextEl) {
                nextEl.classList.add('active');
                nextEl.setAttribute('aria-selected', 'true');
                input.setAttribute('aria-activedescendant', nextEl.id);
                if (typeof nextEl.scrollIntoView === 'function') {
                    nextEl.scrollIntoView({ block: 'nearest' });
                }
                return;
            }
        }
        input.removeAttribute('aria-activedescendant');
    }

    function selectItem(item) {
        if (!item) {return;}
        abortPending();
        let label = item.value ?? item.label ?? item.name ?? '';
        if (label === 'null') {
            label = '';
        }
        input.value = label;
        input.dataset.selectedLabel = label;
        valueOnFocus = label;
        closeMenu();
        if (typeof onSelect === 'function') {
            onSelect(item);
        }
    }

    function renderItems(items) {
        menu.innerHTML = '';
        currentItems = items;
        activeIndex = -1;

        if (!items || items.length === 0) {
            closeMenu();
            return;
        }

        items.forEach((item, index) => {
            const li = document.createElement('li');
            li.id = `${dropdownId}-opt-${index}`;
            li.setAttribute('role', 'option');
            li.className = 'dropdown-item';
            li.style.cursor = 'pointer';

            if (typeof renderItem === 'function') {
                renderItem(item, li);
            } else {
                li.textContent = item.label ?? item.value ?? item.name ?? '';
            }

            li.addEventListener('mousedown', (e) => {
                e.preventDefault();
            });
            li.addEventListener('click', (e) => {
                e.preventDefault();
                selectItem(item);
            });
            li.addEventListener('mouseenter', () => {
                highlightItem(index);
            });

            menu.appendChild(li);
        });

        menu.classList.add('show');
        input.setAttribute('aria-expanded', 'true');
    }

    async function handleInput() {
        const term = input.value.trim();
        if (term.length < minLength) {
            abortPending();
            closeMenu();
            return;
        }

        const thisRequestId = ++requestId;
        if (abortController) {
            abortController.abort();
        }
        abortController = typeof AbortController !== 'undefined' ? new AbortController() : null;

        try {
            let results;
            if (typeof source === 'function') {
                results = await source(term, abortController ? abortController.signal : null);
            } else if (Array.isArray(source)) {
                const lower = term.toLowerCase();
                results = source.filter((item) => {
                    const str = typeof item === 'string' ? item : (item?.label || item?.value || item?.name || '');
                    return str.toLowerCase().includes(lower);
                }).map((item) => typeof item === 'string' ? { label: item, value: item } : item);
            } else {
                results = [];
            }

            if (thisRequestId !== requestId) {return;}
            if (!Array.isArray(results) || results.length === 0) {
                closeMenu();
                return;
            }
            renderItems(results);
        } catch {
            if (thisRequestId !== requestId) {return;}
            closeMenu();
        }
    }

    function handleKeydown(event) {
        if (!menu.classList.contains('show') || currentItems.length === 0) {
            return;
        }

        switch (event.key) {
            case 'ArrowDown':
                event.preventDefault();
                highlightItem(activeIndex < currentItems.length - 1 ? activeIndex + 1 : 0);
                break;
            case 'ArrowUp':
                event.preventDefault();
                highlightItem(activeIndex > 0 ? activeIndex - 1 : currentItems.length - 1);
                break;
            case 'Enter':
                if (activeIndex >= 0 && currentItems[activeIndex]) {
                    event.preventDefault();
                    selectItem(currentItems[activeIndex]);
                }
                break;
            case 'Escape':
                event.preventDefault();
                closeMenu();
                break;
            case 'Tab':
                closeMenu();
                break;
            default:
                break;
        }
    }

    function handleFocus() {
        valueOnFocus = input.value;
        if (input.value && !input.dataset.selectedLabel) {
            input.dataset.selectedLabel = input.value;
        }
    }

    function handleBlur(event) {
        if (event?.relatedTarget && menu.contains(event.relatedTarget)) {
            return;
        }
        abortPending();
        closeMenu();

        const currentValue = input.value;
        const hasChanged = currentValue !== valueOnFocus;

        // If the user did not modify the input while focused, do not clear anything
        if (!hasChanged) {
            return;
        }

        const isSelected = Boolean(input.dataset.selectedLabel && currentValue === input.dataset.selectedLabel);

        if (!isSelected) {
            input.value = '';
            delete input.dataset.selectedLabel;
            valueOnFocus = '';
            if (typeof onClear === 'function') {
                onClear();
            }
        }
    }

    input.addEventListener('input', handleInput);
    input.addEventListener('keydown', handleKeydown);
    input.addEventListener('focus', handleFocus);
    input.addEventListener('blur', handleBlur);

    const onDocClick = (e) => {
        if (!input.contains(e.target) && !menu.contains(e.target)) {
            closeMenu();
        }
    };
    if (typeof document !== 'undefined') {
        document.addEventListener('click', onDocClick);
    }

    const controller = {
        input,
        menu,
        close: closeMenu,
        selectItem,
        destroy: () => {
            abortPending();
            input.removeEventListener('input', handleInput);
            input.removeEventListener('keydown', handleKeydown);
            input.removeEventListener('focus', handleFocus);
            input.removeEventListener('blur', handleBlur);
            if (typeof document !== 'undefined') {
                document.removeEventListener('click', onDocClick);
            }
            if (menu.parentElement) {
                menu.remove();
            }
            delete input._autocompleteController;
        }
    };

    input._autocompleteController = controller;
    return controller;
}

/**
 * Initialise native autocomplete on one or more elements.
 *
 * @param {string|HTMLElement|NodeList|Array} target
 * @param {object} options
 * @returns {object|object[]|null}
 */
export function createAutocomplete(target, options = {}) {
    const elements = resolveElements(target);
    if (elements.length === 0) {return null;}

    const controllers = elements
        .map((el) => attachNativeAutocomplete(el, options))
        .filter(Boolean);

    return controllers.length === 1 ? controllers[0] : controllers;
}

const DEFAULT_MIN_LENGTH = 2;

/**
 * Creates a synthetic jQuery-compatible event object.
 *
 * @param {string} type
 * @param {HTMLElement} element
 * @returns {object}
 */
function createLegacyEvent(type, element) {
    return {
        type,
        target: element,
        currentTarget: element,
        preventDefault: () => {},
    };
}

/**
 * Adapts a legacy jQuery UI style source callback to the native autocomplete interface.
 *
 * @param {Function} sourceFn
 * @param {HTMLElement} element
 * @returns {Function}
 */
function adaptLegacySource(sourceFn, element) {
    return (term) =>
        new Promise((resolve) => {
            let settled = false;
            const handleResults = (results) => {
                if (settled) {return;}
                settled = true;
                Promise.resolve(results)
                    .then((items) => resolve(Array.isArray(items) ? items : []))
                    .catch(() => resolve([]));
            };

            try {
                const fakeContext = { element: [element], id: element.id };
                const res = sourceFn.call(fakeContext, { term }, handleResults);
                if (res && typeof res.then === 'function') {
                    res.then((asyncRes) => {
                        if (!settled && asyncRes !== undefined) {
                            handleResults(asyncRes);
                        }
                    }).catch(() => resolve([]));
                }
            } catch {
                resolve([]);
            }
        });
}

/**
 * Resolves the source configuration for native autocomplete.
 *
 * @param {object} options
 * @param {HTMLElement} element
 * @returns {Function|Array|undefined}
 */
function adaptSource(options, element) {
    const { source, onSelect, onClear, select, change } = options;
    if (typeof source === 'function') {
        const isExplicitNative = typeof onSelect === 'function' || typeof onClear === 'function';
        const isExplicitLegacy = typeof select === 'function' || typeof change === 'function';

        if (isExplicitNative || (!isExplicitLegacy && source.length < 2)) {
            return source;
        }
        return adaptLegacySource(source, element);
    }
    return Array.isArray(source) ? source : undefined;
}

/**
 * Adapts selection callback from legacy options or returns native onSelect.
 *
 * @param {object} options
 * @param {HTMLElement} element
 * @returns {Function|undefined}
 */
function adaptSelectCallback(options, element) {
    if (typeof options.onSelect === 'function') {
        return options.onSelect;
    }
    if (typeof options.select === 'function') {
        return (item) => {
            const fakeEvent = createLegacyEvent('autocompleteselect', element);
            options.select.call(element, fakeEvent, { item });
        };
    }
    return undefined;
}

/**
 * Adapts clear/change callback from legacy options or returns native onClear.
 *
 * @param {object} options
 * @param {HTMLElement} element
 * @returns {Function|undefined}
 */
function adaptClearCallback(options, element) {
    if (typeof options.onClear === 'function') {
        return options.onClear;
    }
    if (typeof options.change === 'function') {
        return () => {
            const fakeEvent = createLegacyEvent('autocompletechange', element);
            options.change.call(element, fakeEvent, { item: null });
        };
    }
    return undefined;
}

/**
 * Assembles native autocomplete configuration from input options for a specific element.
 *
 * @param {HTMLElement} element
 * @param {object} options
 * @returns {object}
 */
function buildNativeOptions(element, options) {
    const nativeOptions = {
        minLength: options.minLength ?? DEFAULT_MIN_LENGTH,
    };

    const source = adaptSource(options, element);
    if (source !== undefined) {
        nativeOptions.source = source;
    }

    const onSelect = adaptSelectCallback(options, element);
    if (onSelect) {
        nativeOptions.onSelect = onSelect;
    }

    const onClear = adaptClearCallback(options, element);
    if (onClear) {
        nativeOptions.onClear = onClear;
    }

    return nativeOptions;
}

/**
 * Backward-compatible safeAutocomplete wrapper using native controller.
 *
 * @param {string|HTMLElement|NodeList|Array|object} selector
 * @param {object} options
 * @returns {boolean} True if at least one element initialised successfully
 */
export function safeAutocomplete(selector, options = {}) {
    const elements = resolveElements(selector);
    if (!elements || elements.length === 0) {
        return false;
    }

    elements.forEach((el) => {
        el._autocompleteLegacyOptions = options;
        const nativeOptions = buildNativeOptions(el, options);
        attachNativeAutocomplete(el, nativeOptions);
    });

    return true;
}

/**
 * Check if autocomplete functionality is available.
 * Always true in DOM-enabled environments.
 *
 * @returns {boolean}
 */
export function isAutocompleteAvailable() {
    return typeof document !== 'undefined';
}

/**
 * Execute callback when autocomplete is ready.
 * Invokes immediately since native autocomplete is built-in.
 *
 * @param {Function} callback
 */
export function whenAutocompleteReady(callback) {
    if (typeof callback !== 'function') {return;}
    callback();
}
