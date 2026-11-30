/**
 * Player and captain autocomplete handlers for admin team forms.
 *
 * @module admin/features/forms/team-autocomplete
 */

import { getAjaxUrl, getAjaxNonce } from '../../../config/ajax-config.js';

/**
 * Fetch player details via asynchronous fetch request for autocomplete dropdowns.
 *
 * @param {string} name
 * @param {string|number|null} [club=null]
 * @param {AbortSignal|null} [signal=null]
 * @returns {Promise<Array|null>}
 */
export async function getPlayerDetails(name, club = null, signal = null) {
    if (typeof window === 'undefined' || typeof fetch !== 'function') return null;

    const url = getAjaxUrl();
    const params = new URLSearchParams();
    params.append('type', 'name');
    params.append('name', name);
    if (club !== null && club !== undefined && club !== '') {
        params.append('club', String(club));
    }
    params.append('security', getAjaxNonce());
    params.append('action', 'racketmanager_get_player_details');

    try {
        const fetchOptions = {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body: params.toString(),
        };
        if (signal) {
            fetchOptions.signal = signal;
        }

        const res = await fetch(url, fetchOptions);
        if (!res.ok) {
            if (typeof alert === 'function') {
                alert('Ajax error on getting player');
            }
            return null;
        }
        const data = await res.json();
        let response = null;
        try {
            response = typeof data?.data === 'string' ? JSON.parse(data.data) : data?.data;
        } catch {
            response = data?.data;
        }
        return response !== undefined ? response : null;
    } catch (err) {
        if (err?.name === 'AbortError') {
            return null;
        }
        if (typeof alert === 'function') {
            alert('Ajax error on getting player');
        }
        return null;
    }
}

function setVal(id, val) {
    const el = document.getElementById(id);
    if (el) {
        el.value = val !== undefined && val !== null ? val : '';
    }
}

/**
 * Attach a lightweight, accessible native dropdown autocomplete to an input element.
 *
 * @param {HTMLInputElement} input
 * @param {object} options
 * @param {number} [options.minLength=2]
 * @param {Function} options.source (term, signal) => Promise<Array>
 * @param {Function} [options.onSelect] (item) => void
 * @param {Function} [options.onClear] () => void
 * @returns {object|null}
 */
export function attachNativeAutocomplete(input, {
    minLength = 2,
    source,
    onSelect,
    onClear,
} = {}) {
    if (!input || typeof input.addEventListener !== 'function') return null;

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
        input.insertAdjacentElement('afterend', menu);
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
        if (!item) return;
        abortPending();
        const label = item.value ?? item.label ?? '';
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
            li.textContent = item.label ?? item.value ?? '';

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
            const results = await source(term, abortController ? abortController.signal : null);
            if (thisRequestId !== requestId) return;
            if (!Array.isArray(results) || results.length === 0) {
                closeMenu();
                return;
            }
            renderItems(results);
        } catch {
            if (thisRequestId !== requestId) return;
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
        const isSelected = Boolean(input.dataset.selectedLabel && currentValue === input.dataset.selectedLabel);

        if (!isSelected) {
            const hasChanged = currentValue !== valueOnFocus;
            if (hasChanged || currentValue.trim() !== '') {
                input.value = '';
                delete input.dataset.selectedLabel;
                valueOnFocus = '';
                if (typeof onClear === 'function') {
                    onClear();
                }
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
    document.addEventListener('click', onDocClick);

    const controller = {
        menu,
        closeMenu,
        selectItem,
        renderItems,
        handleInput,
        handleFocus,
        handleBlur,
        handleKeydown,
        abortPending,
        setValueOnFocus(val) {
            valueOnFocus = val;
        },
        source,
        onSelect,
        onClear,
        destroy() {
            input.removeEventListener('input', handleInput);
            input.removeEventListener('keydown', handleKeydown);
            input.removeEventListener('focus', handleFocus);
            input.removeEventListener('blur', handleBlur);
            document.removeEventListener('click', onDocClick);
            menu.remove();
            delete input._autocompleteController;
        },
    };

    input._autocompleteController = controller;
    return controller;
}

/**
 * Initialize autocompletes on team players, captain, and match secretary inputs if present.
 */
export function initTeamAutocomplete() {
    if (typeof document === 'undefined') return;

    const player1 = document.querySelector('#teamPlayer1');
    if (player1) {
        attachNativeAutocomplete(player1, {
            minLength: 2,
            source: (term, signal) => getPlayerDetails(term, null, signal),
            onSelect: (item) => {
                const playerId = item.playerId ?? item.id ?? '';
                const clubId = item.club_id ?? item.club ?? '';
                const captain = item.captain ?? item.value ?? item.label ?? '';
                const phone = item.contactno ?? item.phone ?? '';
                const email = item.user_email ?? item.email ?? '';

                setVal('teamPlayerId1', playerId);
                setVal('clubId', clubId);
                setVal('captain', captain);
                setVal('captainId', playerId);
                setVal('contactno', phone);
                setVal('contactemail', email);

                const cap = document.getElementById('captain');
                if (cap) {
                    cap.dataset.selectedLabel = captain;
                }

                const team1 = document.getElementById('teamPlayer1')?.value || '';
                const teamPlayer2Val = document.getElementById('teamPlayer2')?.value || '';
                const team = teamPlayer2Val ? (team1 + ' / ' + teamPlayer2Val) : team1;
                setVal('team', team);
            },
            onClear: () => {
                setVal('teamPlayerId1', '');
                setVal('clubId', '');
                setVal('captain', '');
                setVal('captainId', '');
                setVal('contactno', '');
                setVal('contactemail', '');
                setVal('team', '');

                const cap = document.getElementById('captain');
                if (cap) {
                    delete cap.dataset.selectedLabel;
                }
            },
        });
    }

    const player2 = document.querySelector('#teamPlayer2');
    if (player2) {
        attachNativeAutocomplete(player2, {
            minLength: 2,
            source: (term, signal) => getPlayerDetails(term, null, signal),
            onSelect: (item) => {
                const label = item.value ?? item.label ?? '';
                const playerId = item.playerId ?? item.id ?? '';
                setVal('teamPlayerId2', playerId);

                const team1 = document.getElementById('teamPlayer1')?.value || '';
                const team2 = document.getElementById('teamPlayer2')?.value || '';
                const team = team1 ? (team1 + ' / ' + (label || team2)) : (' / ' + (label || team2));
                setVal('team', team);
            },
            onClear: () => {
                setVal('teamPlayerId2', '');
                setVal('team', '');
            },
        });
    }

    const captain = document.querySelector('#captain');
    if (captain) {
        attachNativeAutocomplete(captain, {
            minLength: 2,
            source: (term, signal) => {
                const club = document.getElementById('clubId')?.value || null;
                return getPlayerDetails(term, club, signal);
            },
            onSelect: (item) => {
                const playerId = item.playerId ?? item.id ?? '';
                const phone = item.contactno ?? item.phone ?? '';
                const email = item.user_email ?? item.email ?? '';

                setVal('captainId', playerId);
                setVal('contactno', phone);
                setVal('contactemail', email);
            },
            onClear: () => {
                setVal('captainId', '');
                setVal('contactno', '');
                setVal('contactemail', '');
            },
        });
    }

    const sec = document.querySelector('#match_secretary_name');
    if (sec) {
        attachNativeAutocomplete(sec, {
            minLength: 2,
            source: (term, signal) => {
                const club = document.getElementById('club_id')?.value || null;
                return getPlayerDetails(term, club, signal);
            },
            onSelect: (item) => {
                const playerId = item.playerId ?? item.id ?? '';
                const phone = item.contactno ?? item.phone ?? '';
                const email = item.user_email ?? item.email ?? '';

                setVal('match_secretary', playerId);
                setVal('match_secretary_contact_no', phone);
                setVal('match_secretary_email', email);
            },
            onClear: () => {
                setVal('match_secretary', '');
                setVal('match_secretary_contact_no', '');
                setVal('match_secretary_email', '');
            },
        });
    }
}
