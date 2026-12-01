import { getPlayerDetails, setPlayerDetails } from '../../../src/js/utils/player-utils.js';

describe('player-utils', () => {
    let originalFetch;

    beforeEach(() => {
        originalFetch = global.fetch;
        global.fetch = jest.fn();
        document.body.innerHTML = `
            <input type="text" id="player-name" />
            <input type="hidden" id="player-id" />
            <input type="text" id="contact-no" />
            <input type="text" id="contact-email" />
            <input type="text" id="player-btm" />
            <div id="notify" style="display: none;"></div>
            <input type="text" id="autocomplete-input" class="ui-autocomplete-input" />
            <input type="text" id="plain-input" />
        `;
    });

    afterEach(() => {
        global.fetch = originalFetch;
        jest.restoreAllMocks();
    });

    describe('getPlayerDetails', () => {
        test('successfully fetches and parses player details JSON', async () => {
            const playersData = [
                { id: 1, name: 'John Doe', btm: '123456' },
                { id: 2, name: 'Jane Smith', btm: '654321' }
            ];

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: JSON.stringify(playersData)
                })
            });

            const results = await getPlayerDetails('name', 'John', 10, '#notify', 'F');
            expect(results).toEqual(playersData);
            expect(global.fetch).toHaveBeenCalledWith('/wp-admin/admin-ajax.php', expect.objectContaining({
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                },
                body: expect.stringContaining('action=racketmanager_get_player_details'),
            }));
            const bodyStr = global.fetch.mock.calls[0][1].body;
            expect(bodyStr).toContain('type=name');
            expect(bodyStr).toContain('name=John');
            expect(bodyStr).toContain('club=10');
            expect(bodyStr).toContain('partnerGender=F');
            expect(document.getElementById('notify').style.display).toBe('none');
        });

        test('handles malformed JSON in successful response data', async () => {
            const consoleSpy = jest.spyOn(console, 'error').mockImplementation(() => {});

            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    data: 'invalid json {'
                })
            });

            const results = await getPlayerDetails('name', 'BadJson');
            expect(consoleSpy).toHaveBeenCalledWith('Error parsing player data:', expect.any(Error));
            expect(results).toEqual([]);
        });

        test('handles unsuccessful response with notifyField provided', async () => {
            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: false,
                    data: 'No players found for this club'
                })
            });

            const results = await getPlayerDetails('name', 'Missing', null, '#notify');
            expect(results).toEqual([]);
            const notifyEl = document.getElementById('notify');
            expect(notifyEl.textContent).toBe('No players found for this club');
            expect(notifyEl.classList.contains('error')).toBe(true);
            expect(notifyEl.style.display).not.toBe('none');
        });

        test('handles unsuccessful response with default message when response.data is falsy', async () => {
            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: false,
                    data: ''
                })
            });

            const results = await getPlayerDetails('name', 'Missing', null, '#notify');
            expect(results).toEqual([]);
            expect(document.getElementById('notify').textContent).toBe('Error fetching player details');
        });

        test('handles unsuccessful response when notifyField is null', async () => {
            global.fetch.mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: false,
                    data: 'Some error'
                })
            });

            const results = await getPlayerDetails('name', 'Missing', null, null);
            expect(results).toEqual([]);
            expect(document.getElementById('notify').style.display).toBe('none');
        });

        test('handles HTTP error status with notifyField', async () => {
            const consoleSpy = jest.spyOn(console, 'error').mockImplementation(() => {});

            global.fetch.mockResolvedValueOnce({
                ok: false,
                status: 500,
                statusText: 'Internal Server Error'
            });

            const results = await getPlayerDetails('btm', '999999', null, '#notify');
            expect(consoleSpy).toHaveBeenCalledWith('Player lookup error:', 'Internal Server Error');
            expect(results).toEqual([]);
            const notifyEl = document.getElementById('notify');
            expect(notifyEl.textContent).toBe('Error connecting to server');
            expect(notifyEl.classList.contains('error')).toBe(true);
            expect(notifyEl.style.display).not.toBe('none');
        });

        test('handles network failure with notifyField', async () => {
            const consoleSpy = jest.spyOn(console, 'error').mockImplementation(() => {});

            global.fetch.mockRejectedValueOnce(new Error('Network failure'));

            const results = await getPlayerDetails('btm', '999999', null, '#notify');
            expect(consoleSpy).toHaveBeenCalledWith('Player lookup error:', 'Network failure');
            expect(results).toEqual([]);
            const notifyEl = document.getElementById('notify');
            expect(notifyEl.textContent).toBe('Error connecting to server');
            expect(notifyEl.classList.contains('error')).toBe(true);
            expect(notifyEl.style.display).not.toBe('none');
        });

        test('ignores AbortError when request is cancelled', async () => {
            const consoleSpy = jest.spyOn(console, 'error').mockImplementation(() => {});

            const abortError = new Error('The user aborted a request.');
            abortError.name = 'AbortError';
            global.fetch.mockRejectedValueOnce(abortError);

            const controller = new AbortController();
            const results = await getPlayerDetails('name', 'John', null, '#notify', null, controller.signal);
            expect(consoleSpy).not.toHaveBeenCalled();
            expect(results).toEqual([]);
            expect(document.getElementById('notify').style.display).toBe('none');
        });

        test('returns empty array when window or fetch is not available', async () => {
            delete global.fetch;
            const results = await getPlayerDetails('name', 'John');
            expect(results).toEqual([]);
        });
    });

    describe('setPlayerDetails', () => {
        test('clears form fields when ui.item is null', () => {
            document.getElementById('player-name').value = 'Existing Name';
            document.getElementById('player-id').value = '456';
            document.getElementById('contact-no').value = '0123456789';
            document.getElementById('contact-email').value = 'old@example.com';
            document.getElementById('player-btm').value = '987654';

            setPlayerDetails(
                { item: null },
                '#player-name',
                '#player-id',
                '#contact-no',
                '#contact-email',
                '#player-btm'
            );

            expect(document.getElementById('player-name').value).toBe('');
            expect(document.getElementById('player-id').value).toBe('');
            expect(document.getElementById('contact-no').value).toBe('');
            expect(document.getElementById('contact-email').value).toBe('');
            expect(document.getElementById('player-btm').value).toBe('');
        });

        test('populates form fields when ui.item contains player details', () => {
            const ui = {
                item: {
                    value: 'Alice Cooper',
                    playerId: '101',
                    contactno: '07123456789',
                    user_email: 'alice@example.com',
                    btm: '112233'
                }
            };

            setPlayerDetails(
                ui,
                '#player-name',
                '#player-id',
                '#contact-no',
                '#contact-email',
                '#player-btm'
            );

            expect(document.getElementById('player-name').value).toBe('Alice Cooper');
            expect(document.getElementById('player-id').value).toBe('101');
            expect(document.getElementById('contact-no').value).toBe('07123456789');
            expect(document.getElementById('contact-email').value).toBe('alice@example.com');
            expect(document.getElementById('player-btm').value).toBe('112233');
        });
    });
});
