/**
 * Entry form acceptance checkbox handler
 */

function handleAcceptanceChange(e) {
    if (e.target?.matches?.('#acceptance')) {
        const entrySubmit = document.querySelector('#entrySubmit');
        if (entrySubmit) {
            entrySubmit.style.display = e.target.checked ? '' : 'none';
        }
    }
}

export function initializeAcceptanceCheckbox() {
    const acceptance = document.querySelector('#acceptance');
    const entrySubmit = document.querySelector('#entrySubmit');

    if (acceptance) {
        acceptance.checked = false;
    }
    if (entrySubmit) {
        entrySubmit.style.display = 'none';
    }

    document.removeEventListener('change', handleAcceptanceChange);
    document.addEventListener('change', handleAcceptanceChange);
}
