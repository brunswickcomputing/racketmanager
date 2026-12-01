
/**
 * Browser back/forward button handler
 */

function handlePopstate(event) {
    if (event.state) {
        const pageContentTab = document.querySelector('#pageContentTab');
        if (pageContentTab) {
            pageContentTab.innerHTML = typeof event.state === 'string' ? event.state : (event.state.html || '');
        }
    }
}

export function initializePopstateHandler() {
    globalThis.removeEventListener("popstate", handlePopstate);
    globalThis.addEventListener("popstate", handlePopstate);
}
