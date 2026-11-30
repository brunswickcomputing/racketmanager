
/**
 * Browser back/forward button handler
 */

function handlePopstate(event) {
    if (event.state) {
        const pageContentTab = document.querySelector('#pageContentTab');
        if (pageContentTab) {
            const html = typeof event.state === 'string' ? event.state : (event.state.html || '');
            pageContentTab.innerHTML = html;
        }
    }
}

export function initializePopstateHandler() {
    globalThis.removeEventListener("popstate", handlePopstate);
    globalThis.addEventListener("popstate", handlePopstate);
}
