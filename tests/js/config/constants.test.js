describe('constants', () => {
    let originalRacketmanager;

    beforeEach(() => {
        originalRacketmanager = window.Racketmanager;
        jest.resetModules();
    });

    afterEach(() => {
        window.Racketmanager = originalRacketmanager;
        jest.restoreAllMocks();
    });

    test('initializes window.Racketmanager and exports constants when window.Racketmanager is undefined', async () => {
        delete window.Racketmanager;

        const { LOADING_MODAL, AJAX_TIMEOUT, Racketmanager } = await import(
            '../../../src/js/config/constants.js'
        );

        expect(LOADING_MODAL).toBe('#loadingModal');
        expect(AJAX_TIMEOUT).toBe(30000);
        expect(window.Racketmanager.loadingModal).toBe('#loadingModal');
        expect(Racketmanager).toBe(window.Racketmanager);
    });

    test('preserves existing window.Racketmanager and sets loadingModal if missing', async () => {
        window.Racketmanager = { customProp: 'value' };

        const { Racketmanager } = await import('../../../src/js/config/constants.js');

        expect(window.Racketmanager.customProp).toBe('value');
        expect(window.Racketmanager.loadingModal).toBe('#loadingModal');
        expect(Racketmanager).toBe(window.Racketmanager);
    });

    test('leaves loadingModal unchanged if already present on window.Racketmanager', async () => {
        window.Racketmanager = { loadingModal: '#myCustomModal' };

        const { Racketmanager } = await import('../../../src/js/config/constants.js');

        expect(window.Racketmanager.loadingModal).toBe('#myCustomModal');
        expect(Racketmanager.loadingModal).toBe('#myCustomModal');
    });
});
