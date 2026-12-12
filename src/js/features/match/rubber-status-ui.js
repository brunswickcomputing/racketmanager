/**
 * Rubber Status UI utilities (modular)
 * Replaces legacy Racketmanager.setRubberStatusMessages / setRubberStatusClasses / setTeamMessage
 */

/**
 * Update a single team message block
 * @param {string|HTMLElement} messageRef - CSS selector or element for the message element
 * @param {string} teamMessage - Message text (or falsy to clear)
 */
export function setTeamMessage(messageRef, teamMessage) {
    const el = typeof messageRef === 'string' ? document.querySelector(messageRef) : messageRef;
    if (!el) {return;}
    if (teamMessage) {
        el.innerHTML = teamMessage;
        el.classList.remove('d-none');
        el.classList.add('match-warning');
    } else {
        el.classList.add('d-none');
        el.classList.remove('match-warning');
        el.innerHTML = '';
    }
}

/**
 * Apply status messages for both teams for a given rubber number
 * @param {number|string} rubberNumber
 * @param {Array<[string,string]>} statusMessages - entries like [[teamRef, message], ...]
 */
export function setRubberStatusMessages(rubberNumber, statusMessages) {
    if (!statusMessages) {return;}
    for (const statusMessage of statusMessages) {
        if (!statusMessage) {continue;}
        const teamRef = statusMessage[0];
        const teamMessage = statusMessage[1];
        const messageRef = '#match-message-' + rubberNumber + '-' + teamRef;
        setTeamMessage(messageRef, teamMessage);
    }
}

/**
 * Apply CSS status classes for both teams for a given rubber number
 * @param {number|string} rubberNumber
 * @param {Array<[string,string]>} statusClasses - entries like [[teamRef, className], ...]
 */
export function setRubberStatusClasses(rubberNumber, statusClasses) {
    if (!statusClasses) {return;}
    for (const statusClass of statusClasses) {
        if (!statusClass) {continue;}
        const teamRef = statusClass[0];
        const teamClass = statusClass[1];
        const statusRef = '#match-status-' + rubberNumber + '-' + teamRef;
        const el = document.querySelector(statusRef);
        if (el) {
            el.classList.remove('winner', 'loser', 'tie');
            if (teamClass) {
                teamClass.split(/\s+/).filter(Boolean).forEach(c => el.classList.add(c));
            }
        }
    }
}
