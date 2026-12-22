function showAlert(message, type = 'info') {
    const alertBox = document.getElementById('paymentAlert');
    const alertText = document.getElementById('paymentAlertResponse');
    if (!alertBox || !alertText) {
        return;
    }

    alertBox.classList.remove('alert--success', 'alert--info', 'alert--warning', 'alert--danger');

    const classMap = {
        success: 'alert--success',
        warning: 'alert--warning',
        danger: 'alert--danger',
        info: 'alert--info',
    };
    alertBox.classList.add(classMap[type] || 'alert--info');
    alertText.textContent = message;
    alertBox.style.display = '';
}

const MAX_SDK_ATTEMPTS = 100;

export function initializeStripePaymentComplete(attempt = 0) {
    const alertBox = document.getElementById('paymentAlert');
    const publishableKey = alertBox?.dataset?.publishableKey;
    if (!alertBox || !publishableKey) {
        return;
    }

    if (typeof Stripe !== 'function') {
        if (attempt >= MAX_SDK_ATTEMPTS) {
            showAlert('Payment system failed to load.', 'danger');
            return;
        }
        setTimeout(() => initializeStripePaymentComplete(attempt + 1), 50);
        return;
    }

    let stripe;
    try {
        stripe = Stripe(publishableKey);
    } catch (e) {
        console.error('Failed to initialize Stripe:', e);
        showAlert('Payment system failed to initialize.', 'danger');
        return;
    }

    const params = new URLSearchParams(globalThis.location.search);
    const clientSecret = params.get('payment_intent_client_secret');
    if (!clientSecret) {
        return;
    }

    stripe
        .retrievePaymentIntent(clientSecret)
        .then(({paymentIntent, error}) => {
            if (error || !paymentIntent) {
                showAlert('Something went wrong with payment retrieval.', 'danger');
                return;
            }
            switch (paymentIntent.status) {
                case 'succeeded':
                    showAlert('Payment succeeded', 'success');
                    break;
                case 'processing':
                    showAlert('Your payment is processing.', 'warning');
                    break;
                case 'requires_payment_method':
                    showAlert('Your payment was not successful, please try again.', 'danger');
                    break;
                default:
                    showAlert('Unknown status: ' + paymentIntent.status, 'danger');
                    break;
            }
        })
        .catch((err) => {
            console.error('Stripe error:', err);
            showAlert('An unexpected error occurred.', 'danger');
        });
}
