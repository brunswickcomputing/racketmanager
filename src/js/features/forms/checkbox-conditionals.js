
/**
 * Checkbox conditional visibility handlers
 */

import { handleCheckboxConditional } from '../../utils/dom-utils.js';

function handleCheckboxClick(event) {
    const target = event.target?.closest?.('.noModal[type="checkbox"]') ||
        (event.target?.matches?.('.noModal[type="checkbox"]') ? event.target : null);
    if (target) {
        handleCheckboxConditional(target);
    }
}

export function initializeCheckboxConditionals() {
    // Checkboxes without modals
    document.removeEventListener('click', handleCheckboxClick);
    document.addEventListener('click', handleCheckboxClick);
}
