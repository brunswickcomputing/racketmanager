/**
 * Password show/hide toggle
 */

function handleMouseOver(e) {
    const toggle = e.target?.closest?.('.passwordShow');
    if (toggle) {
        const input = toggle.parentElement?.querySelector('.password');
        if (input && input.getAttribute('type') !== 'text') {
            input.setAttribute('type', 'text');
        }
    }
}

function handleMouseOut(e) {
    const toggle = e.target?.closest?.('.passwordShow');
    if (toggle) {
        const related = e.relatedTarget;
        if (related && toggle.contains(related)) {
            return;
        }
        const input = toggle.parentElement?.querySelector('.password');
        if (input && input.getAttribute('type') !== 'password') {
            input.setAttribute('type', 'password');
        }
    }
}

export function initializePasswordToggle() {
    document.removeEventListener('mouseover', handleMouseOver);
    document.addEventListener('mouseover', handleMouseOver);

    document.removeEventListener('mouseout', handleMouseOut);
    document.addEventListener('mouseout', handleMouseOut);
}
