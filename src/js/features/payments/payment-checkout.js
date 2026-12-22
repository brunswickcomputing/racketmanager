import {createPaymentRequest} from './stripe-api';
import {showMessage, setLoading} from './stripe-helpers';

let stripe;
let elements;

const START_ACTION = 'start-card-checkout';
const SUBMIT_ACTION = 'submit-card-payment';

export function getStripe(publishableKey) {
    if (!publishableKey || typeof Stripe !== 'function') {
        return null;
    }
    try {
        stripe = Stripe(publishableKey);
        return stripe;
    } catch (e) {
        console.error('Stripe initialization failed:', e);
        return null;
    }
}

function checkoutRootFrom(el) {
    return el?.closest?.('[data-checkout]') ?? document.querySelector('[data-checkout]');
}

function readCheckoutContext(el) {
    const root = checkoutRootFrom(el);
    const data = root?.dataset ?? {};
    return {
        publishableKey: data.publishableKey ?? '',
        playerId: data.playerId ?? '',
        playerName: data.playerName ?? '',
        playerEmail: data.playerEmail ?? '',
        playerPhone: data.playerPhone ?? '',
        entryId: data.entryId ?? '',
        tournamentId: data.tournamentId ?? '',
        invoiceId: data.invoiceId ?? '',
        paymentCompleteUrl: data.paymentCompleteUrl ?? '',
        form: root?.querySelector(`[data-action="${SUBMIT_ACTION}"]`) ?? document.querySelector(`[data-action="${SUBMIT_ACTION}"]`),
        startButton: root?.querySelector(`[data-action="${START_ACTION}"]`) ?? document.querySelector(`[data-action="${START_ACTION}"]`),
    };
}

export function createPaymentBlock(clientSecret, context = readCheckoutContext()) {
    if (!stripe) {
        throw new Error('Stripe is not initialised');
    }
    elements = stripe.elements({clientSecret});
    const paymentElement = elements.create('payment', {
        layout: 'accordion',
        defaultValues: {
            billingDetails: {
                name: context.playerName || undefined,
                email: context.playerEmail || undefined,
                phone: context.playerPhone || undefined,
            }
        }
    });
    paymentElement.mount('#payment-element');
    if (context.form) {
        context.form.style.display = '';
    }
}

export async function initialize(context) {
    const startButton = context.startButton;
    if (startButton) {
        startButton.style.display = 'none';
    }
    try {
        const clientSecret = await createPaymentRequest(
            context.entryId,
            context.invoiceId,
            context.tournamentId,
            context.playerId
        );
        if (!clientSecret) {
            showMessage('Unable to start payment.');
            if (startButton) {
                startButton.style.display = '';
            }
            return;
        }
        createPaymentBlock(clientSecret, context);
    } catch (e) {
        console.error('Checkout start failed:', e);
        showMessage(e?.message || 'Unable to start payment.');
        if (startButton) {
            startButton.style.display = '';
        }
    }
}

async function handleSubmit(e, context) {
    e.preventDefault();
    if (!stripe || !elements) {
        showMessage('Payment is not ready yet.');
        return;
    }
    setLoading(true);
    try {
        const {error} = await stripe.confirmPayment({
            elements,
            confirmParams: {
                return_url: context.paymentCompleteUrl,
            },
        });
        if (error) {
            if (error.type === 'card_error' || error.type === 'validation_error') {
                showMessage(error.message);
            } else {
                showMessage('An unexpected error occurred.');
            }
        }
    } catch (err) {
        console.error('Payment confirmation failed:', err);
        showMessage('An unexpected error occurred.');
    } finally {
        setLoading(false);
    }
}

function handleStartCheckoutClick(e) {
    const btn = e.target.closest?.(`[data-action="${START_ACTION}"]`);
    if (!btn) {
        return;
    }
    e.preventDefault();
    const context = readCheckoutContext(btn);
    if (!getStripe(context.publishableKey)) {
        showMessage('Payment system failed to initialize.');
        return;
    }
    initialize(context).catch((err) => {
        console.error('Checkout start failed:', err);
        showMessage('Unable to start payment.');
    });
}

function handlePaymentSubmit(e) {
    const form = e.target.closest?.(`[data-action="${SUBMIT_ACTION}"]`);
    if (!form) {
        return;
    }
    handleSubmit(e, readCheckoutContext(form)).catch((err) => {
        console.error('Payment submit failed:', err);
        showMessage('An unexpected error occurred.');
    });
}

let disposeListeners = null;

export function destroyTournamentCheckout() {
    if (disposeListeners) {
        disposeListeners();
        disposeListeners = null;
    }
}

export function initializeTournamentCheckout() {
    destroyTournamentCheckout();
    const controller = new AbortController();
    document.addEventListener('click', handleStartCheckoutClick, {signal: controller.signal});
    document.addEventListener('submit', handlePaymentSubmit, {signal: controller.signal});
    disposeListeners = () => controller.abort();

    const root = document.querySelector('[data-checkout]');
    if (root) {
        getStripe(root.dataset.publishableKey);
    }
    return destroyTournamentCheckout;
}
