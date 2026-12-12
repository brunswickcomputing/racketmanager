// ------- UI helpers (moved to src/js/features/payments) -------

export function showMessage(messageText) {
    const messageContainer = document.querySelector("#payment-message");

    if (!messageContainer) {
        // Fallback: console log if container is missing
        try {
            console.warn('payment-message container not found');
        } catch (_) {
            // Intentionally ignore logging failure if console.warn is unavailable or throws in restricted environments
        }
        return;
    }

    messageContainer.classList.remove("hidden");
    messageContainer.textContent = messageText;
    setTimeout(function () {
        messageContainer.classList.add("hidden");
        messageContainer.textContent = "";
    }, 4000);
}

// Show a spinner on payment submission
export function setLoading(isLoading) {
    const paymentBlock = document.querySelector('#payment-block');
    if (!paymentBlock) {return;}
    if (isLoading) {
        paymentBlock.classList.add("is-loading");
    } else {
        paymentBlock.classList.remove("is-loading");
    }
}
