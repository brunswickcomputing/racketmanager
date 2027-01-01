/**
 * @jest-environment jsdom
 */

import { clubPlayerRequest, clubPlayerLookup, clubPlayerLookupReset, resetClubPlayerModal, initializeClubPlayerRequest } from '../../../../src/js/features/club/club-player-request.js';

const flush = async () => { for (let i = 0; i < 5; i += 1) { await Promise.resolve(); } };
const years = Array.from({ length: 5 }, (_, i) => `<option value="${1990 + i}">${1990 + i}</option>`).join('');

const renderPlayerModal = (ltaRequired = '1') => {
    const lookupStep = ltaRequired === '1' ? `
        <div id="playerLookupStep">
            <input id="btmLookup" value="103718927" />
            <div id="btmLookupFeedback"></div>
            <button id="clubPlayerLookupSubmit" type="button" data-action="club-player-lookup">Search</button>
        </div>` : '';
    const searchAgain = ltaRequired === '1' ? '<button type="button" data-action="club-player-lookup-reset">Search again</button>' : '';
    const detailsStyle = ltaRequired === '1' ? ' style="display: none;"' : '';

    document.body.innerHTML = `
        <div id="addPlayerModal" data-lta-required="${ltaRequired}">
            <div class="modal-dialog"><div class="modal-content"><div class="modal-body">
                <div id="splash" class="container d-none"></div>
                <form id="playerRequestFrm">
                    <input type="hidden" name="racketmanager_nonce" value="nn" />
                    <input type="hidden" name="club" value="5" />
                    <input type="hidden" id="playerId" name="playerId" value="" />
                    ${lookupStep}
                    <div id="playerDetailsStep"${detailsStyle}>
                        ${searchAgain}
                        <input id="btm" name="btm" />
                        <input id="firstname" name="firstname" /><input id="surname" name="surname" />
                        <input id="email" name="email" />
                        <input type="radio" name="gender" id="genderMale" value="M" />
                        <input type="radio" name="gender" id="genderFemale" value="F" />
                        <select id="year_of_birth" name="year_of_birth"><option value=""></option>${years}</select>
                        <button id="clubPlayerUpdateSubmit" type="button" data-action="club-player-request">Add</button>
                    </div>
                    <div id="playerAddResponse" style="display: none;"><div class="alert__body"><div class="alert__body-inner"><span id="playerAddResponseText"></span></div></div></div>
                </form>
            </div></div></div>
        </div>`;
};

describe('features/club/club-player-request', () => {
    let originalFetch;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();
        window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'nonce-req' };
        originalFetch = global.fetch;
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    describe('clubPlayerRequest', () => {
        test('returns early if form element is absent', async () => {
            await clubPlayerRequest();
            await flush();
            expect(global.fetch).not.toHaveBeenCalled();
        });

        test('submits fetch request, updates alert on success object response', async () => {
            document.body.innerHTML = `
                <div id="playerAddResponse" style="display: none;"></div>
                <div id="playerAddResponseText"></div>
                <form id="playerRequestFrm">
                    <input name="player_name" value="Jane Doe" />
                </form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    data: {
                        status: 'success',
                        msg: 'Player request submitted'
                    }
                })
            });

            await clubPlayerRequest();
            await flush();

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_club_player_request')
            }));

            const alertField = document.getElementById('playerAddResponse');
            const alertText = document.getElementById('playerAddResponseText');

            expect(alertField.className).toContain('alert--success');
            expect(alertText.textContent).toBe('Player request submitted');
            expect(alertField.style.display).not.toBe('none');
        });

        test('handles string response message', async () => {
            document.body.innerHTML = `
                <div id="playerAddResponse" style="display: none;"></div>
                <div id="playerAddResponseText"></div>
                <form id="playerRequestFrm"></form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    data: 'Request processed'
                })
            });

            await clubPlayerRequest();
            await flush();

            expect(document.getElementById('playerAddResponseText').textContent).toBe('Request processed');
            expect(document.getElementById('playerAddResponse').className).toContain('alert--success');
        });

        test('handles fetch error response', async () => {
            document.body.innerHTML = `
                <div id="playerAddResponse" style="display: none;"></div>
                <div id="playerAddResponseText"></div>
                <form id="playerRequestFrm"></form>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: false,
                status: 500,
                statusText: 'Server Error',
                json: async () => ({ data: { message: 'Failed to request player' } })
            });

            await clubPlayerRequest();
            await flush();

            expect(document.getElementById('playerAddResponseText').textContent).toContain('Failed to request player');
            expect(document.getElementById('playerAddResponse').style.display).not.toBe('none');
        });
    });

    describe('initializeClubPlayerRequest', () => {
        test('attaches click listener to submit player request', async () => {
            document.body.innerHTML = `
                <form id="playerRequestFrm"></form>
                <button type="button" id="clubPlayerUpdateSubmit" data-action="club-player-request">Request</button>
            `;

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({ data: 'ok' })
            });

            initializeClubPlayerRequest();
            const btn = document.getElementById('clubPlayerUpdateSubmit');
            btn.click();

            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                body: expect.stringContaining('action=racketmanager_club_player_request')
            }));
        });

        test('ignores click if button has onclick attribute', () => {
            document.body.innerHTML = `
                <form id="playerRequestFrm"></form>
                <button type="button" id="clubPlayerUpdateSubmit" onclick="return false;">Request</button>
            `;

            initializeClubPlayerRequest();
            const btn = document.getElementById('clubPlayerUpdateSubmit');
            btn.click();

            expect(global.fetch).not.toHaveBeenCalled();
        });
    });

    describe('clubPlayerLookup', () => {
        const setup = (ltaRequired = '1') => renderPlayerModal(ltaRequired);
        const ok = (data) => ({ ok: true, json: async () => ({ data }) });
        const vis = (id) => document.getElementById(id).style.display !== 'none';

        test('success prefills details, carries number and year, shows details step', async () => {
            setup();
            global.fetch.mockResolvedValueOnce(ok({ firstname: 'Paul', surname: 'Moffat', year_of_birth: '1992', gender: 'M', msg: 'Player found' }));
            await clubPlayerLookup();
            await flush();

            const sent = global.fetch.mock.calls[0][1].body;
            expect(sent).toContain('action=racketmanager_club_player_lookup');
            expect(sent).toContain('btm=103718927');
            expect(sent).toContain('club=5');
            expect(document.getElementById('btm').value).toBe('103718927');
            expect(document.getElementById('firstname').value).toBe('Paul');
            expect(document.getElementById('surname').value).toBe('Moffat');
            expect(document.getElementById('year_of_birth').value).toBe('1992');
            expect(document.getElementById('genderMale').checked).toBe(true);
            expect(vis('playerDetailsStep')).toBe(true);
            expect(vis('playerLookupStep')).toBe(false);
        });

        test('local hit sets playerId and it is submitted with the form', async () => {
            setup();
            global.fetch.mockResolvedValueOnce(ok({ source: 'local', player_id: 42, firstname: 'Paul', surname: 'Moffat' }));
            await clubPlayerLookup();
            await flush();
            expect(document.getElementById('playerId').value).toBe('42');
            global.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: { status: 'success', msg: 'ok' } }) });
            await clubPlayerRequest();
            expect(global.fetch.mock.calls[1][1].body).toContain('playerId=42');
        });

        test('remote hit leaves playerId empty and clears a previous id', async () => {
            setup();
            document.getElementById('playerId').value = '42';
            global.fetch.mockResolvedValueOnce(ok({ source: 'lta', firstname: 'Remote', surname: 'Player' }));
            await clubPlayerLookup();
            await flush();
            expect(document.getElementById('playerId').value).toBe('');
        });

        test('Search again and modal reset clear playerId', async () => {
            setup();
            global.fetch.mockResolvedValueOnce(ok({ source: 'local', player_id: 42, firstname: 'Paul', surname: 'Moffat' }));
            await clubPlayerLookup();
            await flush();
            clubPlayerLookupReset();
            expect(document.getElementById('playerId').value).toBe('');
            document.getElementById('playerId').value = '9';
            resetClubPlayerModal();
            expect(document.getElementById('playerId').value).toBe('');
        });

        test('stale local response after reset does not set playerId', async () => {
            setup();
            let resolve;
            global.fetch.mockReturnValueOnce(new Promise((r) => { resolve = r; }));
            const pending = clubPlayerLookup();
            await flush();
            clubPlayerLookupReset();
            resolve(ok({ source: 'local', player_id: 42, firstname: 'Late', surname: 'Reply' }));
            await pending;
            await flush();
            expect(document.getElementById('playerId').value).toBe('');
        });

        test('out-of-range year of birth leaves the select blank', async () => {
            setup();
            global.fetch.mockResolvedValueOnce(ok({ firstname: 'A', surname: 'B', year_of_birth: '1850' }));
            await clubPlayerLookup();
            await flush();
            expect(document.getElementById('year_of_birth').value).toBe('');
            expect(vis('playerDetailsStep')).toBe(true);
        });

        test('error shows message in #btmLookupFeedback and keeps details hidden', async () => {
            setup();
            global.fetch.mockResolvedValueOnce({
                ok: false, status: 401, statusText: 'x',
                json: async () => ({ data: { err_msgs: ['Player already registered to this club'], msg: 'm' } }),
            });
            await clubPlayerLookup();
            await flush();

            expect(document.getElementById('btmLookupFeedback').textContent).toBe('Player already registered to this club');
            expect(document.getElementById('btmLookup').classList.contains('is-invalid')).toBe(true);
            expect(vis('playerDetailsStep')).toBe(false);
            expect(document.getElementById('firstname').value).toBe('');
            expect(document.getElementById('clubPlayerLookupSubmit').disabled).toBe(false);
        });

        test('network failure shows inline error', async () => {
            setup();
            global.fetch.mockRejectedValueOnce(new Error('offline'));
            await clubPlayerLookup();
            await flush();
            expect(document.getElementById('btmLookupFeedback').textContent).toBe('offline');
            expect(vis('playerDetailsStep')).toBe(false);
        });

        const splashHidden = () => document.querySelector('#addPlayerModal #splash').classList.contains('d-none');
        const sectionHidden = (id) => document.getElementById(id).classList.contains('d-none');

        test('search shows splash and hides sections while pending, restores after success', async () => {
            setup();
            const btn = document.getElementById('clubPlayerLookupSubmit');
            let resolve;
            global.fetch.mockReturnValueOnce(new Promise((r) => { resolve = r; }));
            const pending = clubPlayerLookup();
            await flush();
            expect(btn.disabled).toBe(true);
            expect(splashHidden()).toBe(false);
            expect(sectionHidden('playerLookupStep')).toBe(true);
            expect(sectionHidden('playerDetailsStep')).toBe(true);
            resolve(ok({ firstname: 'A', surname: 'B' }));
            await pending;
            await flush();
            expect(btn.disabled).toBe(false);
            expect(splashHidden()).toBe(true);
            expect(sectionHidden('playerLookupStep')).toBe(false);
            expect(sectionHidden('playerDetailsStep')).toBe(false);
            expect(vis('playerDetailsStep')).toBe(true);
            expect(vis('playerLookupStep')).toBe(false);
        });

        test('splash hidden and details stay hidden after lookup error and failure', async () => {
            setup();
            global.fetch.mockRejectedValueOnce(new Error('offline'));
            await clubPlayerLookup();
            await flush();
            expect(splashHidden()).toBe(true);
            expect(sectionHidden('playerLookupStep')).toBe(false);
            expect(vis('playerDetailsStep')).toBe(false);
            global.fetch.mockResolvedValueOnce({ ok: false, status: 401, statusText: 'x', json: async () => ({ data: { msg: 'no' } }) });
            await clubPlayerLookup();
            await flush();
            expect(splashHidden()).toBe(true);
            expect(vis('playerDetailsStep')).toBe(false);
            expect(document.getElementById('clubPlayerLookupSubmit').disabled).toBe(false);
        });

        test('stale response does not clear busy while a newer lookup is pending', async () => {
            setup();
            let resolveFirst;
            let resolveSecond;
            global.fetch.mockReturnValueOnce(new Promise((r) => { resolveFirst = r; }));
            global.fetch.mockReturnValueOnce(new Promise((r) => { resolveSecond = r; }));
            const first = clubPlayerLookup();
            const second = clubPlayerLookup();
            resolveFirst(ok({ firstname: 'Old', surname: 'X' }));
            await first;
            await flush();
            expect(splashHidden()).toBe(false);
            expect(document.getElementById('firstname').value).toBe('');
            resolveSecond(ok({ firstname: 'New', surname: 'Y' }));
            await second;
            await flush();
            expect(splashHidden()).toBe(true);
            expect(document.getElementById('firstname').value).toBe('New');
        });

        test('reset clears busy and a late response is ignored', async () => {
            setup();
            let resolve;
            global.fetch.mockReturnValueOnce(new Promise((r) => { resolve = r; }));
            const pending = clubPlayerLookup();
            await flush();
            clubPlayerLookupReset();
            expect(splashHidden()).toBe(true);
            expect(document.getElementById('clubPlayerLookupSubmit').disabled).toBe(false);
            resolve(ok({ firstname: 'Late', surname: 'Reply' }));
            await pending;
            await flush();
            expect(document.getElementById('firstname').value).toBe('');
            expect(vis('playerDetailsStep')).toBe(false);
            expect(splashHidden()).toBe(true);
        });

        test('modal close while pending resets, restores sections and invalidates response', async () => {
            setup();
            initializeClubPlayerRequest();
            let resolve;
            global.fetch.mockReturnValueOnce(new Promise((r) => { resolve = r; }));
            const pending = clubPlayerLookup();
            await flush();
            document.getElementById('addPlayerModal').dispatchEvent(new Event('hidden.bs.modal', { bubbles: true }));
            expect(splashHidden()).toBe(true);
            expect(sectionHidden('playerLookupStep')).toBe(false);
            resolve(ok({ firstname: 'A', surname: 'B' }));
            await pending;
            await flush();
            expect(document.getElementById('firstname').value).toBe('');
            expect(vis('playerDetailsStep')).toBe(false);
        });

        test('lookup reset clears year of birth and returns to search step', async () => {
            setup();
            global.fetch.mockResolvedValueOnce(ok({ firstname: 'Paul', surname: 'Moffat', year_of_birth: '1992' }));
            await clubPlayerLookup();
            await flush();
            clubPlayerLookupReset();
            expect(document.getElementById('year_of_birth').value).toBe('');
            expect(document.getElementById('btm').value).toBe('');
            expect(vis('playerLookupStep')).toBe(true);
        });

        test('modal reset shows lookup step when LTA number is required', () => {
            setup('1');
            resetClubPlayerModal();
            expect(vis('playerLookupStep')).toBe(true);
            expect(vis('playerDetailsStep')).toBe(false);
        });

        test('modal reset shows details immediately when LTA number is not required', () => {
            setup('0');
            resetClubPlayerModal();
            expect(vis('playerDetailsStep')).toBe(true);
            expect(document.getElementById('playerLookupStep')).toBeNull();
        });

        test('hidden.bs.modal event resets the modal', async () => {
            setup();
            const reloadPage = jest.fn();
            initializeClubPlayerRequest({ reloadPage });
            global.fetch.mockResolvedValueOnce(ok({ firstname: 'Paul', surname: 'Moffat' }));
            await clubPlayerLookup();
            await flush();
            document.getElementById('addPlayerModal').dispatchEvent(new Event('hidden.bs.modal', { bubbles: true }));
            expect(reloadPage).not.toHaveBeenCalled();
            expect(document.getElementById('firstname').value).toBe('');
            expect(vis('playerDetailsStep')).toBe(false);
        });
    });

    describe('submit success and reload', () => {
        let reload;
        const hide = () => document.getElementById('addPlayerModal').dispatchEvent(new Event('hidden.bs.modal', { bubbles: true }));
        beforeEach(() => {
            reload = jest.fn();
            renderPlayerModal('0');
            initializeClubPlayerRequest({ reloadPage: reload });
        });

        const setupLtaModal = () => {
            renderPlayerModal('1');
            initializeClubPlayerRequest({ reloadPage: reload });
        };

        const lookupLtaPlayer = async () => {
            global.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: { firstname: 'Jane', surname: 'Player' } }) });
            await clubPlayerLookup();
            await flush();
        };

        const submitParts = () => {
            const btn = document.getElementById('clubPlayerUpdateSubmit');
            return { btn };
        };

        test('non-LTA Add shows splash while pending, restores details, and keeps the button disabled after success', async () => {
            const { btn } = submitParts();
            expect(document.querySelector('#addPlayerModal .modal-body #playerRequestFrm')).not.toBeNull();
            expect(document.getElementById('playerLookupStep')).toBeNull();
            expect(document.getElementById('playerDetailsStep').style.display).not.toBe('none');
            let resolve;
            global.fetch.mockReturnValueOnce(new Promise((r) => { resolve = r; }));
            const pending = clubPlayerRequest();
            expect(btn.disabled).toBe(true);
            expect(document.querySelector('#addPlayerModal #splash').classList.contains('d-none')).toBe(false);
            expect(document.getElementById('playerDetailsStep').classList.contains('d-none')).toBe(true);
            resolve({ ok: true, json: async () => ({ data: { status: 'success', msg: 'Added' } }) });
            await pending;
            await flush();
            expect(document.querySelector('#addPlayerModal #splash').classList.contains('d-none')).toBe(true);
            expect(document.getElementById('playerDetailsStep').classList.contains('d-none')).toBe(false);
            expect(btn.disabled).toBe(true);
        });

        test('LTA Add preserves the inline-hidden lookup step after success and keeps Add disabled', async () => {
            setupLtaModal();
            await lookupLtaPlayer();
            const lookupStep = document.getElementById('playerLookupStep');
            const detailsStep = document.getElementById('playerDetailsStep');
            const { btn } = submitParts();
            expect(lookupStep.style.display).toBe('none');

            let resolve;
            global.fetch.mockReturnValueOnce(new Promise((r) => { resolve = r; }));
            const pending = clubPlayerRequest();
            expect(document.querySelector('#addPlayerModal #splash').classList.contains('d-none')).toBe(false);
            expect(lookupStep.classList.contains('d-none')).toBe(true);
            expect(detailsStep.classList.contains('d-none')).toBe(true);
            resolve({ ok: true, json: async () => ({ data: { status: 'success', msg: 'Added' } }) });
            await pending;
            await flush();

            expect(document.querySelector('#addPlayerModal #splash').classList.contains('d-none')).toBe(true);
            expect(lookupStep.classList.contains('d-none')).toBe(false);
            expect(lookupStep.style.display).toBe('none');
            expect(detailsStep.classList.contains('d-none')).toBe(false);
            expect(detailsStep.style.display).not.toBe('none');
            expect(btn.disabled).toBe(true);
        });

        test('LTA Add restores details after an error and keeps the lookup step inline-hidden', async () => {
            setupLtaModal();
            await lookupLtaPlayer();
            const lookupStep = document.getElementById('playerLookupStep');
            const detailsStep = document.getElementById('playerDetailsStep');
            const { btn } = submitParts();
            global.fetch.mockRejectedValueOnce(new Error('offline'));

            await clubPlayerRequest();
            await flush();

            expect(document.querySelector('#addPlayerModal #splash').classList.contains('d-none')).toBe(true);
            expect(lookupStep.classList.contains('d-none')).toBe(false);
            expect(lookupStep.style.display).toBe('none');
            expect(detailsStep.classList.contains('d-none')).toBe(false);
            expect(detailsStep.style.display).not.toBe('none');
            expect(btn.disabled).toBe(false);
        });

        test('searching for another LTA player re-enables Add after a successful add', async () => {
            setupLtaModal();
            await lookupLtaPlayer();
            const { btn } = submitParts();
            global.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: { status: 'success', msg: 'Added' } }) });
            await clubPlayerRequest();
            await flush();
            expect(btn.disabled).toBe(true);

            clubPlayerLookupReset();
            expect(btn.disabled).toBe(false);
            expect(document.getElementById('playerDetailsStep').style.display).toBe('none');
            global.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: { firstname: 'Different', surname: 'Player' } }) });
            await clubPlayerLookup();
            await flush();
            expect(document.getElementById('firstname').value).toBe('Different');
            expect(btn.disabled).toBe(false);
        });

        test('a failed add for a second LTA player leaves Add enabled for retry', async () => {
            setupLtaModal();
            await lookupLtaPlayer();
            const { btn } = submitParts();
            global.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: { status: 'success', msg: 'Added' } }) });
            await clubPlayerRequest();
            await flush();
            expect(btn.disabled).toBe(true);

            clubPlayerLookupReset();
            await lookupLtaPlayer();
            global.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: { status: 'danger', msg: 'Nope' } }) });
            await clubPlayerRequest();
            await flush();
            expect(btn.disabled).toBe(false);

            global.fetch.mockRejectedValueOnce(new Error('offline'));
            await clubPlayerRequest();
            await flush();
            expect(btn.disabled).toBe(false);
        });

        test('splash hidden and button re-enabled after error response', async () => {
            const { btn } = submitParts();
            global.fetch.mockResolvedValueOnce({ ok: false, status: 500, statusText: 'x', json: async () => ({ data: {} }) });
            await clubPlayerRequest();
            await flush();
            expect(btn.disabled).toBe(false);
            expect(document.querySelector('#addPlayerModal #splash').classList.contains('d-none')).toBe(true);
            expect(document.getElementById('playerDetailsStep').classList.contains('d-none')).toBe(false);
        });

        test('splash hidden and button re-enabled after network failure', async () => {
            const { btn } = submitParts();
            global.fetch.mockRejectedValueOnce(new Error('down'));
            await clubPlayerRequest();
            await flush();
            expect(btn.disabled).toBe(false);
            expect(document.querySelector('#addPlayerModal #splash').classList.contains('d-none')).toBe(true);
        });

        test('late error after modal close does not reload', async () => {
            const { btn } = submitParts();
            let resolve;
            global.fetch.mockReturnValueOnce(new Promise((r) => { resolve = r; }));
            const pending = clubPlayerRequest();
            resetClubPlayerModal();
            hide();
            resolve({ ok: true, json: async () => ({ data: { status: 'danger', msg: 'No' } }) });
            await pending;
            await flush();
            expect(reload).not.toHaveBeenCalled();
            expect(btn.disabled).toBe(false);
            expect(document.getElementById('playerAddResponseText').textContent).toBe('');
            hide();
            expect(reload).not.toHaveBeenCalled();
        });

        test('late http failure after modal close does not reload', async () => {
            let resolve;
            global.fetch.mockReturnValueOnce(new Promise((r) => { resolve = r; }));
            const pending = clubPlayerRequest();
            resetClubPlayerModal();
            hide();
            resolve({ ok: false, status: 500, statusText: 'x', json: async () => ({ data: {} }) });
            await pending;
            await flush();
            expect(reload).not.toHaveBeenCalled();
        });

        test('modal close during pending request resets and late success reloads once without UI changes', async () => {
            const { btn } = submitParts();
            let resolve;
            global.fetch.mockReturnValueOnce(new Promise((r) => { resolve = r; }));
            const pending = clubPlayerRequest();
            expect(btn.disabled).toBe(true);
            resetClubPlayerModal();
            hide();
            expect(btn.disabled).toBe(false);
            resolve({ ok: true, json: async () => ({ data: { status: 'success', msg: 'Late' } }) });
            await pending;
            await flush();
            expect(btn.disabled).toBe(false);
            expect(document.getElementById('playerAddResponseText').textContent).toBe('');
            expect(reload).toHaveBeenCalledTimes(1);
            hide();
            expect(reload).toHaveBeenCalledTimes(1);
        });

        test('success disables submit and closing the modal reloads once', async () => {
            global.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: { status: 'success', msg: 'Added' } }) });
            await clubPlayerRequest();
            await flush();
            expect(document.getElementById('clubPlayerUpdateSubmit').disabled).toBe(true);
            expect(reload).not.toHaveBeenCalled();
            hide();
            expect(reload).toHaveBeenCalledTimes(1);
            hide();
            expect(reload).toHaveBeenCalledTimes(1);
        });

        test('closing without a successful add does not reload', async () => {
            global.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: { status: 'danger', msg: 'No' } }) });
            await clubPlayerRequest();
            await flush();
            expect(document.getElementById('clubPlayerUpdateSubmit').disabled).toBe(false);
            hide();
            expect(reload).not.toHaveBeenCalled();
        });

        test('delegated click on the lookup action triggers the lookup fetch', async () => {
            setupLtaModal();
            global.fetch.mockResolvedValueOnce({ ok: true, json: async () => ({ data: { firstname: 'A', surname: 'B' } }) });
            document.getElementById('clubPlayerLookupSubmit').click();
            await Promise.resolve();
            expect(global.fetch).toHaveBeenCalledTimes(1);
            expect(global.fetch.mock.calls[0][1].body).toContain('racketmanager_club_player_lookup');
        });
    });
});
