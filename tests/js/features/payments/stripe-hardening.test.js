/** @jest-environment jsdom */
let mod;
let createPaymentRequest;
const CHECKOUT_DOM = '<div data-checkout data-publishable-key="pk_test" data-player-id="p1" data-entry-id="e1" data-tournament-id="t1" data-invoice-id="i1" data-payment-complete-url="http://localhost/complete"><button type="button" data-action="start-card-checkout"></button><form data-action="submit-card-payment" style="display:none"><div id="payment-element"></div></form><div id="payment-message" class="hidden"></div></div>';

describe('stripe hardening', () => {
    let errSpy;
    beforeEach(async () => {
        jest.resetModules();
        errSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
        document.body.innerHTML = '';
        jest.doMock('../../../../src/js/features/payments/stripe-api.js', () => ({ createPaymentRequest: jest.fn() }));
        ({ createPaymentRequest } = await import('../../../../src/js/features/payments/stripe-api.js'));
        mod = await import('../../../../src/js/features/payments/payment-checkout.js');
    });
    afterEach(() => {
        mod.destroyTournamentCheckout();
        jest.clearAllTimers();
        jest.useRealTimers();
        errSpy.mockRestore();
        delete global.Stripe;
    });

    test('getStripe returns null without key or Stripe.js', () => {
        expect(mod.getStripe('')).toBeNull();
        expect(mod.getStripe('pk_test')).toBeNull();
    });

    test('getStripe returns null when Stripe constructor throws', () => {
        global.Stripe = () => { throw new Error('bad key'); };
        expect(mod.getStripe('pk_test')).toBeNull();
    });

    test('getStripe returns the Stripe instance on success', () => {
        const instance = { elements: jest.fn() };
        global.Stripe = jest.fn(() => instance);
        expect(mod.getStripe('pk_test')).toBe(instance);
    });

    test('createPaymentBlock throws when Stripe is not initialised', () => {
        expect(() => mod.createPaymentBlock('secret')).toThrow();
    });

    test('createPaymentBlock propagates mount failure', () => {
        global.Stripe = jest.fn(() => ({
            elements: () => ({ create: () => ({ mount: () => { throw new Error('mount'); } }) }),
        }));
        mod.getStripe('pk_test');
        expect(() => mod.createPaymentBlock('secret')).toThrow('mount');
    });

    test('click retries getStripe after late Stripe.js load and mounts the block', async () => {
        jest.useFakeTimers();
        document.body.innerHTML = CHECKOUT_DOM;
        mod.initializeTournamentCheckout();
        const mount = jest.fn();
        global.Stripe = jest.fn(() => ({ elements: () => ({ create: () => ({ mount }) }) }));
        createPaymentRequest.mockResolvedValue('secret');
        document.querySelector('[data-action="start-card-checkout"]').click();
        await Promise.resolve();
        await Promise.resolve();
        expect(global.Stripe).toHaveBeenCalledWith('pk_test');
        expect(mount).toHaveBeenCalledWith('#payment-element');
        expect(document.querySelector('[data-action="submit-card-payment"]').style.display).toBe('');
    });

    test('click shows an error when Stripe.js is still unavailable', () => {
        jest.useFakeTimers();
        document.body.innerHTML = CHECKOUT_DOM;
        mod.initializeTournamentCheckout();
        document.querySelector('[data-action="start-card-checkout"]').click();
        expect(document.getElementById('payment-message').textContent).toBe('Payment system failed to initialize.');
        expect(createPaymentRequest).not.toHaveBeenCalled();
    });

    test('empty client secret shows error and re-shows the button', async () => {
        jest.useFakeTimers();
        document.body.innerHTML = CHECKOUT_DOM;
        global.Stripe = jest.fn(() => ({ elements: jest.fn() }));
        mod.initializeTournamentCheckout();
        createPaymentRequest.mockResolvedValue('');
        const btn = document.querySelector('[data-action="start-card-checkout"]');
        btn.click();
        await Promise.resolve();
        await Promise.resolve();
        expect(document.getElementById('payment-message').textContent).toBe('Unable to start payment.');
        expect(btn.style.display).toBe('');
    });

    test('second click succeeds after a mount failure', async () => {
        jest.useFakeTimers();
        document.body.innerHTML = CHECKOUT_DOM;
        const mount = jest.fn()
            .mockImplementationOnce(() => { throw new Error('mount failed'); })
            .mockImplementation(() => {});
        global.Stripe = jest.fn(() => ({ elements: () => ({ create: () => ({ mount }) }) }));
        mod.initializeTournamentCheckout();
        createPaymentRequest.mockResolvedValue('secret');
        const btn = document.querySelector('[data-action="start-card-checkout"]');
        btn.click();
        await Promise.resolve();
        await Promise.resolve();
        expect(document.getElementById('payment-message').textContent).toBe('mount failed');
        expect(btn.style.display).toBe('');
        btn.click();
        await Promise.resolve();
        await Promise.resolve();
        expect(mount).toHaveBeenCalledTimes(2);
        expect(document.querySelector('[data-action="submit-card-payment"]').style.display).toBe('');
    });

    test('rejected confirmPayment resets loading state', async () => {
        const confirmPayment = jest.fn().mockRejectedValue(new Error('network'));
        const mount = jest.fn();
        global.Stripe = jest.fn(() => ({ confirmPayment, elements: () => ({ create: () => ({ mount }) }) }));
        jest.useFakeTimers();
        document.body.innerHTML = '<div data-checkout data-publishable-key="pk_test" data-payment-complete-url="http://localhost/complete"><div id="payment-block"><form data-action="submit-card-payment"><button type="submit"></button></form></div><div id="payment-message" class="hidden"></div></div>';
        mod.initializeTournamentCheckout();
        mod.createPaymentBlock('secret');
        document.querySelector('[data-action="submit-card-payment"]').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        expect(document.getElementById('payment-block').classList.contains('is-loading')).toBe(true);
        await Promise.resolve();
        await Promise.resolve();
        await Promise.resolve();
        expect(confirmPayment).toHaveBeenCalled();
        expect(document.getElementById('payment-block').classList.contains('is-loading')).toBe(false);
        expect(document.getElementById('payment-message').textContent).toBe('An unexpected error occurred.');
    });
});
