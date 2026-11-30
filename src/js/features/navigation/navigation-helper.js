/**
 * Navigation helper for URL redirections (allows test mocking in jsdom)
 */
export const navigationHelper = {
    redirect(url) {
        if (typeof globalThis !== 'undefined') {
            globalThis.location = url;
        }
    }
};
