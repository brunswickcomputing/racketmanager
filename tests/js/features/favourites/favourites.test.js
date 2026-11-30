import { toggleFavourite, initializeFavourites } from '../../../../src/js/features/favourites/favourites.js';

describe('favourites without jQuery', () => {
    let originalFetch;
    let originalJQuery;

    beforeEach(() => {
        originalFetch = global.fetch;
        originalJQuery = global.jQuery;
        delete global.jQuery;
        delete window.jQuery;
        window.ajax_var = { url: '/wp-admin/admin-ajax.php', ajax_nonce: 'favourite-nonce' };
        document.body.innerHTML = '<button data-js="add-favourite" data-favourite="42" data-type="player" data-status="0"><i></i><span>Save</span></button><div id="fav-msg-42" style="display:none"></div>';
        global.fetch = jest.fn();
    });

    afterEach(() => {
        global.fetch = originalFetch;
        global.jQuery = originalJQuery;
        window.jQuery = originalJQuery;
        document.body.innerHTML = '';
    });

    test('delegated click posts the favourite fields and updates the icon', async () => {
        global.fetch.mockResolvedValue({ ok: true, json: async () => ({ success: true }) });
        initializeFavourites();
        initializeFavourites();
        document.querySelector('[data-js="add-favourite"] span').click();
        await new Promise((resolve) => setTimeout(resolve, 0));
        expect(global.fetch).toHaveBeenCalledTimes(1);
        const [url, options] = global.fetch.mock.calls[0];
        expect(url).toBe('/wp-admin/admin-ajax.php');
        expect(options.method).toBe('POST');
        expect(new URLSearchParams(options.body).get('action')).toBe('racketmanager_add_favourite');
        expect(new URLSearchParams(options.body).get('id')).toBe('42');
        expect(new URLSearchParams(options.body).get('type')).toBe('player');
        expect(new URLSearchParams(options.body).get('security')).toBe('favourite-nonce');
        expect(document.querySelector('[data-js="add-favourite"]').dataset.status).toBe('1');
        expect(document.querySelector('i').classList.contains('fav-icon-svg-selected')).toBe(true);
    });

    test('server failure displays the returned message', async () => {
        global.fetch.mockResolvedValue({ ok: true, json: async () => ({ success: false, data: 'Cannot save favourite' }) });
        await toggleFavourite(document.querySelector('[data-js="add-favourite"]'));
        const message = document.getElementById('fav-msg-42');
        expect(message.textContent).toBe('Cannot save favourite');
        expect(message.classList.contains('message-error')).toBe(true);
        expect(message.style.display).not.toBe('none');
    });
});
