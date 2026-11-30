/**
 * Admin AJAX actions and calculations for tournaments, leagues, and seasons.
 *
 * @module admin/features/ajax/admin-ajax
 */

import { getAjaxUrl, getAjaxNonce } from '../../../config/ajax-config.js';

/**
 * Update UI field visibility based on import option.
 *
 * @param {string} option
 */
export function getImportOption(option) {
    const showIds = [];
    const hideIds = [];

    if (option === 'table' || option === 'fixtures') {
        showIds.push('competitions', 'events', 'leagues', 'seasons');
        hideIds.push('clubs');
    } else if (option === 'clubplayers') {
        showIds.push('clubs');
        hideIds.push('competitions', 'events', 'leagues', 'seasons');
    } else if (option === 'players') {
        hideIds.push('clubs', 'competitions', 'events', 'leagues', 'seasons');
    }

    showIds.forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.style.display = '';
    });
    hideIds.forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.style.display = 'none';
    });
}

/**
 * Determine the age prefix ('U{age} ', 'O{age} ', or '') for an event name.
 *
 * @param {string} ageLimit
 * @returns {string}
 */
function getAgeLimitPrefix(ageLimit) {
    if (!ageLimit || ageLimit === 'open') {
        return '';
    }
    const ageNum = Number.parseInt(ageLimit, 10);
    if (Number.isNaN(ageNum)) {
        return '';
    }
    if (ageNum <= 21) {
        return `U${ageLimit} `;
    }
    if (ageNum >= 30) {
        return `O${ageLimit} `;
    }
    return '';
}

/**
 * Get selected option text from a select element.
 *
 * @param {HTMLSelectElement|null} selectEl
 * @returns {string}
 */
function getSelectedOptionText(selectEl) {
    if (!selectEl?.value || !selectEl.options || selectEl.selectedIndex < 0) {
        return '';
    }
    return selectEl.options[selectEl.selectedIndex]?.text || '';
}

/**
 * Autopopulate event name from type and age limit if empty.
 */
export function setEventName() {
    const eventNameEl = document.getElementById('event_name');
    if (!eventNameEl || eventNameEl.value) {
        return;
    }

    const typeEl = document.getElementById('type');
    const typeText = getSelectedOptionText(typeEl);
    if (!typeText) {
        return;
    }

    const ageLimitEl = document.getElementById('age_limit');
    const ageLimit = ageLimitEl?.value;
    if (!ageLimit) {
        return;
    }

    const prefix = getAgeLimitPrefix(ageLimit);
    eventNameEl.value = `${prefix}${typeText}`;
}

/**
 * Amend a date string by a given number of days.
 *
 * @param {string} date
 * @param {number} adjustment
 * @returns {string}
 */
export function amendDate(date, adjustment) {
    const newDate = new Date(date);
    newDate.setDate(newDate.getDate() + adjustment);
    const year = newDate.toLocaleString('default', { year: 'numeric' });
    const month = newDate.toLocaleString('default', { month: '2-digit' });
    const day = newDate.toLocaleString('default', { day: '2-digit' });
    return year + '-' + month + '-' + day;
}

/**
 * Calculate and set league end date based on start date and round settings.
 */
export function setEndDate() {
    const compTypeEl = document.getElementById('competitionType');
    if (compTypeEl?.value === 'league') {
        const dateStart = document.getElementById('dateStart')?.value;
        const dateEndEl = document.getElementById('dateEnd');
        const roundLength = Number.parseFloat(document.getElementById('round_length')?.value || '0');
        const roundLengthWeeks = roundLength / 7;
        const fillerWeeks = Number.parseFloat(document.getElementById('filler_weeks')?.value || '0') || 0;
        const homeAwayDiff = Number.parseFloat(document.getElementById('home_away_diff')?.value || '0') || 0;
        const numMatchDays = Number.parseFloat(document.getElementById('num_match_days')?.value || '0');

        if (dateStart && roundLengthWeeks && numMatchDays && dateEndEl) {
            const endDateGapWeeks = (roundLengthWeeks * numMatchDays) + fillerWeeks + homeAwayDiff;
            const endDateGap = (endDateGapWeeks * 7) - 1;
            dateEndEl.value = amendDate(dateStart, endDateGap);
        }
    }
}

/**
 * Calculate and set number of match days based on max teams and home/away option.
 */
export function setNumMatchDays() {
    const homeAwayEl = document.getElementById('homeAwayTrue');
    const maxTeamsEl = document.getElementById('max_teams');
    const numMatchDaysEl = document.getElementById('num_match_days');
    if (!maxTeamsEl || !numMatchDaysEl) return;

    let maxTeams = Number.parseInt(maxTeamsEl.value, 10);
    const homeAway = homeAwayEl ? Boolean(homeAwayEl.checked) : false;
    let numMatchDays = 0;
    if (maxTeams && !Number.isNaN(maxTeams)) {
        if (maxTeams % 2 !== 0) {
            maxTeams++;
        }
        numMatchDays = maxTeams - 1;
        if (homeAway) {
            numMatchDays = numMatchDays * 2;
        }
        numMatchDaysEl.value = numMatchDays;
    }
}

/**
 * Set an input element's value, falling back to an empty string if nullish.
 *
 * @param {HTMLInputElement|null} element
 * @param {string|number|null|undefined} value
 */
function setDateFieldValue(element, value) {
    if (element) {
        element.value = value ?? '';
    }
}

/**
 * Fade out or hide a notification element after a specified delay using CSS transitions.
 *
 * @param {HTMLElement|null} element
 * @param {number} [delayMs=10000]
 */
export function fadeOutNotification(element, delayMs = 10000) {
    if (!element) {
        return;
    }
    setTimeout(() => {
        element.style.transition = 'opacity 0.4s ease';
        element.style.opacity = '0';
        setTimeout(() => {
            element.style.display = 'none';
            element.style.opacity = '';
            element.style.transition = '';
        }, 400);
    }, delayMs);
}

/**
 * Execute an admin AJAX POST request using native fetch.
 *
 * @param {string} action
 * @param {Record<string, *>} data
 * @returns {Promise<{ ok: boolean, data: *, statusText: string, responseJSON: * }|null>}
 */
async function postAdminAjax(action, data = {}) {
    if (typeof window === 'undefined' || typeof fetch !== 'function') {
        return null;
    }

    const url = getAjaxUrl();
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(data)) {
        if (value !== undefined && value !== null) {
            params.append(key, String(value));
        }
    }
    params.append('action', action);
    params.append('security', getAjaxNonce());

    try {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body: params.toString(),
        });

        let json = null;
        try {
            json = await res.json();
        } catch {
            json = null;
        }

        if (!res.ok) {
            return {
                ok: false,
                statusText: res.statusText || 'Error',
                responseJSON: json,
                data: null,
            };
        }

        return {
            ok: true,
            statusText: res.statusText || 'OK',
            responseJSON: json,
            data: json,
        };
    } catch (err) {
        return {
            ok: false,
            statusText: err?.message || 'Network Error',
            responseJSON: null,
            data: null,
        };
    }
}

/**
 * Set tournament open, closing, and withdrawal dates via AJAX.
 *
 * @returns {Promise<void>}
 */
export async function setTournamentOpenDate() {
    const dateOpenEl = document.getElementById('dateOpen');
    const dateStart = document.getElementById('dateStart')?.value || '';
    const dateCloseEl = document.getElementById('dateClose');
    const dateWithdrawEl = document.getElementById('dateWithdraw');
    const grade = document.getElementById('grade')?.value || '';

    const notify1 = document.getElementById('alert-dates');
    if (notify1) {
        notify1.style.display = 'none';
        notify1.classList.remove('alert--success', 'alert--danger');
    }
    const notify2 = document.getElementById('alert-dates-response');
    if (notify2) {
        notify2.textContent = '';
    }

    const response = await postAdminAjax('racketmanager_set_tournament_dates', {
        dateStart,
        grade,
    });
    if (!response) {
        return;
    }

    if (response.ok) {
        if (notify2) {
            notify2.textContent = response.data?.data?.msg || '';
        }
        if (response.data?.data) {
            setDateFieldValue(dateOpenEl, response.data.data.date_open);
            setDateFieldValue(dateCloseEl, response.data.data.date_closing);
            setDateFieldValue(dateWithdrawEl, response.data.data.date_withdraw);
        }
        if (notify1) {
            notify1.classList.add('alert--success');
            fadeOutNotification(notify1);
        }
    } else {
        if (notify2) {
            if (response.responseJSON) {
                notify2.innerHTML = response.responseJSON.data;
            } else {
                notify2.textContent = response.statusText;
            }
        }
        if (notify1) {
            notify1.classList.add('alert--danger');
        }
    }
    if (notify1) {
        notify1.style.display = '';
    }
}

/**
 * Send fixtures email notification via AJAX.
 *
 * @param {Event} [e]
 * @param {string|number} [eventId]
 * @returns {Promise<void>}
 */
export async function sendFixtures(e, eventId) {
    if (e && typeof e.preventDefault === 'function') e.preventDefault();
    const notify1 = document.getElementById('alert-season');
    if (notify1) {
        notify1.style.display = 'none';
        notify1.classList.remove('alert--success', 'alert--danger');
    }
    const notify2 = document.getElementById('alert-season-response');
    if (notify2) notify2.textContent = '';

    const response = await postAdminAjax('racketmanager_send_fixtures', {
        eventId,
    });
    if (!response) {
        return;
    }

    if (response.ok) {
        const message = response.data?.data?.msg || '';
        if (notify2) notify2.textContent = message;
        if (notify1) notify1.classList.add('alert--success');
    } else {
        if (notify2) {
            if (response.responseJSON) {
                notify2.innerHTML = response.responseJSON.data;
            } else {
                notify2.textContent = response.statusText;
            }
        }
        if (notify1) notify1.classList.add('alert--danger');
    }
    if (notify1) notify1.style.display = '';
}

/**
 * Notify tournament entries are open via AJAX.
 *
 * @param {Event} [e]
 * @param {string|number} [tournamentId]
 * @returns {Promise<void>}
 */
export async function notifyTournamentEntryOpen(e, tournamentId) {
    if (e && typeof e.preventDefault === 'function') e.preventDefault();
    const notify1 = document.getElementById('alert-tournaments');
    if (notify1) {
        notify1.style.display = 'none';
        notify1.classList.remove('alert--success', 'alert--danger');
    }
    const notify2 = document.getElementById('alert-tournaments-response');
    if (notify2) notify2.textContent = '';

    const response = await postAdminAjax('racketmanager_notify_tournament_entries_open', {
        tournamentId,
    });
    if (!response) {
        return;
    }

    if (response.ok) {
        if (notify2) notify2.textContent = response.data?.data;
        if (notify1) notify1.classList.add('alert--success');
    } else {
        if (notify2) {
            if (response.responseJSON) {
                notify2.innerHTML = response.responseJSON.data;
            } else {
                notify2.textContent = response.statusText;
            }
        }
        if (notify1) notify1.classList.add('alert--danger');
    }
    if (notify1) notify1.style.display = '';
}

/**
 * Notify competition entries are open via AJAX.
 *
 * @param {Event} [e]
 * @param {string|number} [competitionId]
 * @param {string|number} [season]
 * @returns {Promise<void>}
 */
export async function notify_open(e, competitionId, season) {
    if (e && typeof e.preventDefault === 'function') e.preventDefault();
    const notify1 = document.getElementById('alert-season');
    if (notify1) {
        notify1.style.display = 'none';
        notify1.classList.remove('alert--success', 'alert--danger');
    }
    const notify2 = document.getElementById('alert-season-response');
    if (notify2) notify2.textContent = '';

    const response = await postAdminAjax('racketmanager_notify_competition_entries_open', {
        competitionId,
        season,
    });
    if (!response) {
        return;
    }

    if (response.ok) {
        if (notify2) notify2.textContent = response.data?.data;
        if (notify1) notify1.classList.add('alert--success');
    } else {
        if (notify2) {
            if (response.responseJSON) {
                notify2.innerHTML = response.responseJSON.data;
            } else {
                notify2.textContent = response.statusText;
            }
        }
        if (notify1) notify1.classList.add('alert--danger');
    }
    if (notify1) notify1.style.display = '';
}

/**
 * Email league constitution via AJAX.
 *
 * @param {Event} [e]
 * @param {string|number} [eventId]
 * @returns {Promise<void>}
 */
export async function emailConstitution(e, eventId) {
    if (e && typeof e.preventDefault === 'function') e.preventDefault();
    const notify = document.getElementById('notifyMessage-constitution');
    if (notify) {
        notify.style.display = 'none';
        notify.className = '';
    }

    const response = await postAdminAjax('racketmanager_email_constitution', {
        eventId,
    });
    if (!response) {
        return;
    }

    if (response.ok) {
        if (notify) {
            notify.textContent = response.data?.data;
            notify.style.display = '';
            notify.className = 'message-success';
            fadeOutNotification(notify, 10000);
        }
    } else {
        if (notify) {
            if (response.responseJSON) {
                notify.textContent = response.responseJSON.data;
            } else {
                notify.textContent = response.statusText;
            }
            notify.style.display = '';
            notify.className = 'message-error';
        }
    }
}

/**
 * Notify match teams via AJAX.
 *
 * @param {string|number} matchId
 * @returns {Promise<void>}
 */
export async function notifyTeams(matchId) {
    const notify = document.getElementById('notifyMessage-' + matchId);
    if (notify) {
        notify.style.display = 'none';
        notify.className = '';
    }

    const response = await postAdminAjax('racketmanager_notify_teams', {
        matchId,
    });
    if (!response) {
        return;
    }

    if (response.ok) {
        if (notify) {
            notify.textContent = response.data?.data?.message || '';
            notify.style.display = '';
            notify.className = 'message-success';
            fadeOutNotification(notify, 10000);
        }
    } else {
        if (notify) {
            if (response.responseJSON) {
                notify.textContent = response.responseJSON.data;
            } else {
                notify.textContent = response.statusText;
            }
            notify.style.display = '';
            notify.className = 'message-error';
        }
    }
}

/**
 * Insert home stadium into match location field via AJAX.
 *
 * @param {string|number} team_id
 * @param {number} i
 * @returns {Promise<void>}
 */
export async function insertHomeStadium(team_id, i) {
    const feedback = document.getElementById('feedback');
    if (feedback) {
        feedback.classList.remove('message-error');
        feedback.textContent = '';
    }
    const locationInput = document.getElementById('location_' + i);

    const response = await postAdminAjax('racketmanager_insert_home_stadium', {
        team_id,
    });
    if (!response) {
        return;
    }

    if (response.ok) {
        if (locationInput?.value === '') {
            locationInput.value = response.data?.data;
        }
    } else {
        if (feedback) {
            if (response.responseJSON) {
                feedback.innerHTML = response.responseJSON.data;
            } else {
                feedback.textContent = response.statusText;
            }
            feedback.style.display = '';
            feedback.classList.add('message-error');
        }
    }
}

/**
 * Autopopulate match dates across fixture rows in add mode.
 *
 * @param {string} match_date
 * @param {number} i
 * @param {number} max_matches
 * @param {string} mode
 */
export function setMatchDate(match_date, i, max_matches, mode) {
    if (i === 0 && mode === 'add') {
        for (let xx = 1; xx < max_matches; xx++) {
            const el = document.getElementById('myDatePicker[' + xx + ']');
            if (el) {
                el.value = match_date;
            }
        }
    }
}

/**
 * Autopopulate match day across fixture rows in add mode.
 *
 * @param {string|number} match_day
 * @param {number} i
 * @param {number} max_matches
 * @param {string} mode
 */
export function setMatchDayPopUp(match_day, i, max_matches, mode) {
    if (i === 0 && mode === 'add') {
        for (let xx = 1; xx < max_matches; xx++) {
            const el = document.getElementById('match_day_' + xx);
            if (el) {
                el.value = match_day;
            }
        }
    }
}

/**
 * Save additional points for a league table row via AJAX.
 *
 * @param {string|number} points
 * @param {string|number} table_id
 * @param {Function} [reloadPage] page reload collaborator, defaults to window.location.reload
 * @returns {Promise<boolean>}
 */
export async function saveAddPoints(points, table_id, reloadPage = () => window.location.reload()) {
    const notify = document.getElementById('feedback_' + table_id);
    if (notify) {
        notify.classList.remove('message-error');
        notify.style.display = 'none';
        notify.textContent = '';
    }
    const loading = document.getElementById('loading_' + table_id);
    if (loading) {
        loading.style.display = 'inline';
        const pluginUrl = typeof RacketManagerAjaxL10n !== 'undefined' ? RacketManagerAjaxL10n.pluginUrl : '';
        loading.innerHTML = '<img alt="loading" src="' + pluginUrl + '/images/loading.gif" />';
    }

    try {
        const response = await postAdminAjax('racketmanager_save_add_points', {
            table_id,
            points,
        });
        if (!response) {
            return false;
        }

        if (response.ok) {
            if (loading) {
                loading.style.display = 'none';
            }
            reloadPage();
            return true;
        }

        if (notify) {
            if (response.responseJSON) {
                notify.textContent = response.responseJSON.data;
            } else {
                notify.textContent = response.statusText;
            }
            notify.style.display = 'inline-block';
            notify.classList.add('message-error');
        }
        return false;
    } finally {
        if (loading) {
            loading.style.display = 'none';
        }
    }
}
