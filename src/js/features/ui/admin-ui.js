/**
 * Admin UI widgets and behaviours: tooltips, popovers,
 * sortable tables, and scroll navigation.
 * Uses native Bootstrap 5 components, native HTML5 Drag and Drop,
 * and browser Fetch API without jQuery.
 *
 * @module features/ui/admin-ui
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';

let activeDraggedRow = null;
let initialNextSibling = null;
let isDropped = false;
let goTopScrollHandler = null;
let goTopClickHandler = null;

/**
 * Escape HTML special characters to prevent XSS.
 *
 * @param {string} str
 * @returns {string}
 */
function escapeHtml(str) {
    if (typeof str !== 'string') {return '';}
    return str
        .replaceAll("&", '&amp;')
        .replaceAll("<", '&lt;')
        .replaceAll(">", '&gt;')
        .replaceAll("\"", '&quot;')
        .replaceAll("'", '&#39;');
}

/**
 * Extract player ID from element ID string (e.g. 'player_12' -> '12').
 *
 * @param {HTMLElement|object|null} link
 * @returns {string|undefined}
 */
function extractPlayerId(link) {
    const id = link?.id || '';
    const splitId = id.split('_');
    return splitId[1];
}

/**
 * Format player clubs array as HTML list.
 *
 * @param {Array<object>} clubs
 * @returns {string}
 */
function formatPlayerClubsSuccess(clubs) {
    if (!Array.isArray(clubs) || clubs.length === 0) {
        return 'Player not linked to clubs';
    }
    let message = '';
    for (const club of clubs) {
        message += escapeHtml(club?.name || '') + '<br />';
    }
    return message;
}

/**
 * Format error payload from player clubs request.
 *
 * @param {Response} response
 * @param {object|null} data
 * @returns {string}
 */
function formatPlayerClubsError(response, data) {
    const errorPayload = data?.data || data?.responseJSON?.data;
    if (!errorPayload || !Array.isArray(errorPayload)) {
        return escapeHtml(response.statusText || '');
    }
    let message = escapeHtml(errorPayload[0] || '');
    if (Array.isArray(errorPayload[1])) {
        for (const errorMsg of errorPayload[1]) {
            message += '<br />' + escapeHtml(errorMsg || '');
        }
    }
    return message;
}

/**
 * Safely parse JSON response from fetch.
 *
 * @param {Response} response
 * @returns {Promise<object|null>}
 */
async function safeParseResponseJson(response) {
    try {
        return await response.json();
    } catch {
        return null;
    }
}

/**
 * Fetch and format player clubs for popover display using native fetch.
 *
 * @param {HTMLElement|object|null} link
 * @returns {Promise<string>} Formatted HTML list of clubs or error message.
 */
export async function showPlayerClubs(link) {
    if (typeof window === 'undefined' || typeof document === 'undefined' || typeof fetch !== 'function') {
        return '';
    }

    const player = extractPlayerId(link);
    const formData = new URLSearchParams();
    if (player !== undefined) {
        formData.append('player', String(player));
    }
    formData.append('action', 'racketmanager_get_player_clubs');
    formData.append('security', getAjaxNonce());

    try {
        const response = await fetch(getAjaxUrl(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body: formData.toString(),
        });

        const data = await safeParseResponseJson(response);
        if (response.ok) {
            return formatPlayerClubsSuccess(data?.data);
        }
        return formatPlayerClubsError(response, data);
    } catch (err) {
        return escapeHtml(err?.message || 'Network error');
    }
}

/**
 * Dispose existing Bootstrap tooltip instances within the given root.
 *
 * @param {Document|HTMLElement} [root]
 */
export function disposeTooltips(root = (typeof document !== 'undefined' ? document : null)) {
    if (!root || typeof root.querySelectorAll !== 'function') {return;}
    const bs = typeof window !== 'undefined' ? window.bootstrap : null;
    if (!bs || typeof bs.Tooltip?.getInstance !== 'function') {return;}

    const elements = root.querySelectorAll('[data-bs-toggle="tooltip"]');
    for (const el of elements) {
        const existing = bs.Tooltip.getInstance(el);
        if (existing && typeof existing.dispose === 'function') {
            existing.dispose();
        }
    }
}

/**
 * Initialise Bootstrap 5 native tooltips.
 *
 * @param {Document|HTMLElement} [root]
 */
export function initTooltips(root = (typeof document !== 'undefined' ? document : null)) {
    if (!root || typeof root.querySelectorAll !== 'function') {return;}
    const bs = typeof window !== 'undefined' ? window.bootstrap : null;
    if (!bs || typeof bs.Tooltip !== 'function') {return;}

    disposeTooltips(root);

    const elements = root.querySelectorAll('[data-bs-toggle="tooltip"]');
    for (const el of elements) {
        new bs.Tooltip(el);
    }
}

/**
 * Dispose existing Bootstrap popover instances within the given root.
 *
 * @param {Document|HTMLElement} [root]
 */
export function disposePopovers(root = (typeof document !== 'undefined' ? document : null)) {
    if (!root || typeof root.querySelectorAll !== 'function') {return;}
    const bs = typeof window !== 'undefined' ? window.bootstrap : null;

    const elements = root.querySelectorAll('[data-bs-toggle="popover"]');
    for (const el of elements) {
        if (el._popoverShowHandler) {
            el.removeEventListener('show.bs.popover', el._popoverShowHandler);
            delete el._popoverShowHandler;
        }
        if (el._popoverHiddenHandler) {
            el.removeEventListener('hidden.bs.popover', el._popoverHiddenHandler);
            delete el._popoverHiddenHandler;
        }
        delete el._popoverLoading;
        delete el._popoverLoaded;
        if (bs && typeof bs.Popover?.getInstance === 'function') {
            const existing = bs.Popover.getInstance(el);
            if (existing && typeof existing.dispose === 'function') {
                existing.dispose();
            }
        }
    }
}

/**
 * Initialise Bootstrap 5 native popovers with dynamic async player club loading.
 *
 * @param {Document|HTMLElement} [root]
 */
export function initPopovers(root = (typeof document !== 'undefined' ? document : null)) {
    if (!root || typeof root.querySelectorAll !== 'function') {return;}
    const bs = typeof window !== 'undefined' ? window.bootstrap : null;
    if (!bs || typeof bs.Popover !== 'function') {return;}

    disposePopovers(root);

    const elements = root.querySelectorAll('[data-bs-toggle="popover"]');
    for (const el of elements) {
        const popover = new bs.Popover(el, {
            placement: el.dataset.bsPlacement || 'left',
            html: true,
            content: () => el.dataset.bsContent || 'Please wait...',
        });

        const handleShow = async () => {
            // Guard against re-entrant calls when Bootstrap 5.3 setContent() re-fires show.bs.popover
            if (el._popoverLoading || el._popoverLoaded) {
                return;
            }
            el._popoverLoading = true;
            try {
                const content = await showPlayerClubs(el);
                el._popoverLoaded = true;
                if (typeof popover.setContent === 'function') {
                    popover.setContent({ '.popover-body': content });
                } else if (popover.tip) {
                    const body = popover.tip.querySelector('.popover-body');
                    if (body) {
                        body.innerHTML = content;
                    }
                }
            } catch (err) {
                el._popoverLoaded = true;
                const errorContent = escapeHtml(err?.message || 'Error loading clubs');
                if (typeof popover.setContent === 'function') {
                    popover.setContent({ '.popover-body': errorContent });
                } else if (popover.tip) {
                    const body = popover.tip.querySelector('.popover-body');
                    if (body) {
                        body.innerHTML = errorContent;
                    }
                }
            } finally {
                el._popoverLoading = false;
            }
        };

        const handleHidden = () => {
            el._popoverLoaded = false;
        };

        el._popoverShowHandler = handleShow;
        el._popoverHiddenHandler = handleHidden;
        el.addEventListener('show.bs.popover', handleShow);
        el.addEventListener('hidden.bs.popover', handleHidden);
    }
}

/**
 * Initialise "go to top" button scroll trigger and click action using window.scrollTo.
 */
export function initGoTop() {
    if (typeof window === 'undefined' || typeof document === 'undefined') {return;}

    if (goTopScrollHandler) {
        window.removeEventListener('scroll', goTopScrollHandler);
    }
    if (goTopClickHandler) {
        document.removeEventListener('click', goTopClickHandler);
    }

    goTopScrollHandler = function () {
        const scrollTop = window.scrollY || document.documentElement?.scrollTop || 0;
        const goTopElements = document.querySelectorAll('.go-top');
        for (const el of goTopElements) {
            if (scrollTop > 800) {
                el.classList.add('show');
            } else {
                el.classList.remove('show');
            }
        }
    };

    goTopClickHandler = function (e) {
        const target = e.target;
        const btn = target && typeof target.closest === 'function' ? target.closest('.go-top') : null;
        if (btn) {
            e.preventDefault();
            e.stopPropagation();
            if (typeof window.scrollTo === 'function') {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }
    };

    window.addEventListener('scroll', goTopScrollHandler);
    document.addEventListener('click', goTopClickHandler);
}

/**
 * Update visible rank inputs and zebra striping classes on standings rows following reorder.
 *
 * @param {HTMLTableSectionElement} tbody
 */
export function updateRowRanks(tbody) {
    if (!tbody || typeof tbody.querySelectorAll !== 'function') {return;}
    const rows = tbody.querySelectorAll('tr');
    const hasAlternate = Boolean(tbody.querySelector('tr.alternate'));

    rows.forEach((row, index) => {
        const rankInput = row.querySelector('input.rank-input');
        if (rankInput) {
            rankInput.value = String(index + 1);
        }
        if (hasAlternate) {
            if (index % 2 === 1) {
                row.classList.add('alternate');
            } else {
                row.classList.remove('alternate');
            }
        }
    });
}

/**
 * Dispose drag-and-drop listeners on standings tables.
 *
 * @param {Document|HTMLElement} [root]
 */
export function disposeStandingsSortable(root = (typeof document !== 'undefined' ? document : null)) {
    if (!root || typeof root.querySelectorAll !== 'function') {return;}
    const tables = root.querySelectorAll('.standings-table.sortable');
    for (const tbody of tables) {
        if (typeof tbody._sortableCleanup === 'function') {
            tbody._sortableCleanup();
            delete tbody._sortableCleanup;
        }
    }
}

/**
 * Initialise native HTML5 drag-and-drop sortable on standings tables.
 *
 * @param {Document|HTMLElement} [root]
 */
export function initStandingsSortable(root = (typeof document !== 'undefined' ? document : null)) {
    if (!root || typeof root.querySelectorAll !== 'function') {return;}

    disposeStandingsSortable(root);

    const tables = root.querySelectorAll('.standings-table.sortable');
    for (const tbody of tables) {
        let lastPointerDownTarget = null;

        const rows = tbody.querySelectorAll('tr');
        for (const row of rows) {
            row.setAttribute('draggable', 'true');
            row.style.cursor = 'move';
            const links = row.querySelectorAll('a');
            for (const link of links) {
                link.setAttribute('draggable', 'false');
            }
        }

        const handlePointerDown = (ev) => {
            lastPointerDownTarget = ev.target;
        };

        const handleDragStart = (ev) => {
            const row = ev.target && typeof ev.target.closest === 'function' ? ev.target.closest('tr') : null;
            if (row?.parentElement !== tbody) {return;}

            const interactiveTarget = lastPointerDownTarget || ev.target;
            const interactive = interactiveTarget && typeof interactiveTarget.closest === 'function'
                ? interactiveTarget.closest('input:not([disabled]), select, textarea, button')
                : null;
            if (interactive) {
                if (typeof ev.preventDefault === 'function') {
                    ev.preventDefault();
                }
                lastPointerDownTarget = null;
                return;
            }

            activeDraggedRow = row;
            initialNextSibling = row.nextSibling;
            isDropped = false;

            if (ev.dataTransfer) {
                ev.dataTransfer.effectAllowed = 'move';
                ev.dataTransfer.setData('text/plain', row.id || 'row');
            }

            row.classList.add('dragging');
            setTimeout(() => {
                if (row?.classList.contains('dragging')) {
                    row.style.opacity = '0.5';
                }
            }, 0);
        };

        const handleDragOver = (ev) => {
            if (activeDraggedRow?.parentElement !== tbody) {return;}
            ev.preventDefault();
            if (ev.dataTransfer) {
                ev.dataTransfer.dropEffect = 'move';
            }

            const targetRow = ev.target && typeof ev.target.closest === 'function' ? ev.target.closest('tr') : null;
            if (!targetRow || targetRow === activeDraggedRow || targetRow.parentElement !== tbody) {return;}

            const children = Array.from(tbody.children);
            const currentIndex = children.indexOf(activeDraggedRow);
            const targetIndex = children.indexOf(targetRow);
            if (targetIndex !== -1 && targetIndex !== currentIndex) {
                const rect = typeof targetRow.getBoundingClientRect === 'function' ? targetRow.getBoundingClientRect() : null;
                let placeAfter = currentIndex < targetIndex;
                if (rect && rect.height > 0 && typeof ev.clientY === 'number') {
                    placeAfter = ev.clientY > (rect.top + rect.height / 2);
                }
                tbody.insertBefore(activeDraggedRow, placeAfter ? targetRow.nextSibling : targetRow);
            }
        };

        const handleDrop = (ev) => {
            ev.preventDefault();
            isDropped = true;
            updateRowRanks(tbody);
        };

        const handleDragEnd = () => {
            lastPointerDownTarget = null;
            if (activeDraggedRow) {
                if (!isDropped && initialNextSibling !== undefined && initialNextSibling !== activeDraggedRow) {
                    initialNextSibling.before(activeDraggedRow);
                }
                activeDraggedRow.classList.remove('dragging');
                activeDraggedRow.style.opacity = '';
                updateRowRanks(tbody);
            }
            activeDraggedRow = null;
            initialNextSibling = null;
            isDropped = false;
        };

        tbody.addEventListener('pointerdown', handlePointerDown);
        tbody.addEventListener('mousedown', handlePointerDown);
        tbody.addEventListener('dragstart', handleDragStart);
        tbody.addEventListener('dragover', handleDragOver);
        tbody.addEventListener('drop', handleDrop);
        tbody.addEventListener('dragend', handleDragEnd);

        tbody._sortableCleanup = () => {
            tbody.removeEventListener('pointerdown', handlePointerDown);
            tbody.removeEventListener('mousedown', handlePointerDown);
            tbody.removeEventListener('dragstart', handleDragStart);
            tbody.removeEventListener('dragover', handleDragOver);
            tbody.removeEventListener('drop', handleDrop);
            tbody.removeEventListener('dragend', handleDragEnd);
        };
    }

    const sortableEls = root.querySelectorAll('.sortable');
    for (const el of sortableEls) {
        el.style.cursor = 'move';
    }
}

/**
 * Apply miscellaneous UI setup (hide top links, disable rank inputs, active filter value).
 *
 * @param {Document|HTMLElement} [root]
 */
export function initMiscellaneousUI(root = (typeof document !== 'undefined' ? document : null)) {
    if (!root || typeof root.querySelectorAll !== 'function') {return;}

    // Hide top-links in documentation
    const topLinks = root.querySelectorAll('.top-link');
    for (const link of topLinks) {
        link.style.display = 'none';
    }

    // Disable rank input fields
    const rankInputs = root.querySelectorAll('input.rank-input');
    for (const input of rankInputs) {
        input.disabled = true;
    }

    // Set js-active value to 1
    const activeInputs = root.querySelectorAll('#teams-filter > input.js-active');
    for (const input of activeInputs) {
        input.value = '1';
    }
}

/**
 * Initialise all admin UI enhancements.
 *
 * @param {Document|HTMLElement} [root]
 */
export function initAdminUI(root = (typeof document !== 'undefined' ? document : null)) {
    initTooltips(root);
    initPopovers(root);
    initGoTop();
    initStandingsSortable(root);
    initMiscellaneousUI(root);
}

export { initAdminUI as initializeAdminUI };
