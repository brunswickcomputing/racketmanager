/**
 * @jest-environment jsdom
 */

function checkoutMarkup(extra = '') {
    return `
        <div data-checkout
             data-publishable-key="pk_test_123"
             data-player-id="player-9"
             data-player-name="Alice"
             data-player-email="alice@example.com"
             data-player-phone="0712345678"
             data-entry-id="entry-1"
             data-tournament-id="tourn-10"
             data-invoice-id="inv-5"
             data-payment-complete-url="http://localhost/complete">
            <button type="button" data-action="start-card-checkout">Pay Now</button>
            <form data-action="submit-card-payment" style="display: none;">
                <div id="payment-element"></div>
                <div id="payment-block">
                    <button type="submit" id="submit">
                        <span id="button-text">Pay now</span>
                        <span id="spinner" class="spinner hidden"></span>
                    </button>
                </div>
                ${extra}
            </form>
            <div id="payment-message" class="hidden"></div>
        </div>
    `;
}

function startButton() {
    return document.querySelector('[data-action="start-card-checkout"]');
}

function paymentForm() {
    return document.querySelector('[data-action="submit-card-payment"]');
}

describe('features/payments/payment-checkout', () => {
    let mockStripe;
    let mockElements;
    let mockPaymentElement;
    let paymentCheckoutModule;
    let stripeApiModule;

    beforeEach(() => {
        document.body.innerHTML = '';
        jest.clearAllMocks();

        mockPaymentElement = {
            mount: jest.fn()
        };
        mockElements = {
            create: jest.fn().mockReturnValue(mockPaymentElement)
        };
        mockStripe = {
            elements: jest.fn().mockReturnValue(mockElements),
            confirmPayment: jest.fn().mockResolvedValue({})
        };
        window.Stripe = jest.fn().mockReturnValue(mockStripe);

        jest.resetModules();
        stripeApiModule = require('../../../../src/js/features/payments/stripe-api.js');
        paymentCheckoutModule = require('../../../../src/js/features/payments/payment-checkout.js');
    });

    afterEach(() => {
        paymentCheckoutModule.destroyTournamentCheckout();
        jest.useRealTimers();
        delete window.Stripe;
        jest.restoreAllMocks();
    });

    test('exits early if neither checkout button nor payment form exist', () => {
        paymentCheckoutModule.initializeTournamentCheckout();
        expect(window.Stripe).not.toHaveBeenCalled();
    });

    test('initializes Stripe with the publishable key', () => {
        document.body.innerHTML = checkoutMarkup();
        paymentCheckoutModule.initializeTournamentCheckout();
        expect(window.Stripe).toHaveBeenCalledWith('pk_test_123');
    });

    test('handles Stripe constructor throwing an error', () => {
        const consoleErrorSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
        window.Stripe.mockImplementation(() => {
            throw new Error('Stripe crashed');
        });

        document.body.innerHTML = checkoutMarkup();
        paymentCheckoutModule.initializeTournamentCheckout();

        expect(consoleErrorSpy).toHaveBeenCalled();
        expect(document.getElementById('payment-message').textContent).toBe('');
    });

    test('clicking checkout button starts payment and mounts Stripe element', async () => {
        document.body.innerHTML = checkoutMarkup();
        jest.spyOn(stripeApiModule, 'createPaymentRequest').mockResolvedValue('secret_123');

        paymentCheckoutModule.initializeTournamentCheckout();
        startButton().click();

        await new Promise(resolve => setTimeout(resolve, 20));

        expect(stripeApiModule.createPaymentRequest).toHaveBeenCalledWith('entry-1', 'inv-5', 'tourn-10', 'player-9');
        expect(mockStripe.elements).toHaveBeenCalledWith({ clientSecret: 'secret_123' });
        expect(mockElements.create).toHaveBeenCalledWith('payment', expect.objectContaining({
            layout: 'accordion',
            defaultValues: {
                billingDetails: {
                    name: 'Alice',
                    email: 'alice@example.com',
                    phone: '0712345678'
                }
            }
        }));
        expect(mockPaymentElement.mount).toHaveBeenCalledWith('#payment-element');
        expect(paymentForm().style.display).toBe('');
        expect(startButton().style.display).toBe('none');
    });

    test('handles checkout start failure gracefully and re-shows checkout button', async () => {
        const consoleErrorSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
        document.body.innerHTML = checkoutMarkup();
        jest.spyOn(stripeApiModule, 'createPaymentRequest').mockRejectedValue(new Error('Gateway error'));

        paymentCheckoutModule.initializeTournamentCheckout();
        const checkoutBtn = startButton();
        checkoutBtn.click();

        await new Promise(resolve => setTimeout(resolve, 20));

        expect(consoleErrorSpy).toHaveBeenCalled();
        expect(document.getElementById('payment-message').textContent).toBe('Gateway error');
        expect(checkoutBtn.style.display).not.toBe('none');
    });

    test('handles successful confirmPayment with no error and resets loading state', async () => {
        document.body.innerHTML = checkoutMarkup();
        paymentCheckoutModule.initializeTournamentCheckout();
        paymentCheckoutModule.createPaymentBlock('secret_123');

        const confirmPromise = new Promise(() => {});
        mockStripe.confirmPayment.mockReturnValueOnce(confirmPromise);

        paymentForm().dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        expect(document.getElementById('payment-block').classList.contains('is-loading')).toBe(true);

        mockStripe.confirmPayment.mockResolvedValueOnce({});
        paymentForm().dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        await new Promise(resolve => setTimeout(resolve, 20));

        expect(mockStripe.confirmPayment).toHaveBeenCalledWith({
            elements: mockElements,
            confirmParams: {
                return_url: 'http://localhost/complete',
            },
        });
        expect(document.getElementById('payment-block').classList.contains('is-loading')).toBe(false);
    });

    test('handles card_error and validation_error from confirmPayment', async () => {
        document.body.innerHTML = checkoutMarkup();
        paymentCheckoutModule.initializeTournamentCheckout();
        paymentCheckoutModule.createPaymentBlock('secret_123');

        mockStripe.confirmPayment.mockResolvedValueOnce({
            error: { type: 'card_error', message: 'Your card was declined.' }
        });
        paymentForm().dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        await new Promise(resolve => setTimeout(resolve, 20));
        expect(document.getElementById('payment-message').textContent).toBe('Your card was declined.');

        mockStripe.confirmPayment.mockResolvedValueOnce({
            error: { type: 'validation_error', message: 'Incomplete card details.' }
        });
        paymentForm().dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        await new Promise(resolve => setTimeout(resolve, 20));
        expect(document.getElementById('payment-message').textContent).toBe('Incomplete card details.');
    });

    test('handles unexpected error type from confirmPayment', async () => {
        document.body.innerHTML = checkoutMarkup();
        paymentCheckoutModule.initializeTournamentCheckout();
        paymentCheckoutModule.createPaymentBlock('secret_123');

        mockStripe.confirmPayment.mockResolvedValueOnce({
            error: { type: 'api_error', message: 'Boom' }
        });
        paymentForm().dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        await new Promise(resolve => setTimeout(resolve, 20));
        expect(document.getElementById('payment-message').textContent).toBe('An unexpected error occurred.');
    });
});
