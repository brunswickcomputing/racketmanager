/**
 * Modal utility functions
 * Shared utilities for modal operations using native Bootstrap 5 APIs
 */

if (typeof document !== 'undefined') {
    document.addEventListener('show.bs.modal', (e) => {
        if (e.target && e.target instanceof Element) {
            e.target._bsModalShowPending = true;
        }
    }, true);
    document.addEventListener('shown.bs.modal', (e) => {
        if (e.target && e.target instanceof Element) {
            e.target._bsModalShowPending = false;
        }
    }, true);
    document.addEventListener('hidden.bs.modal', (e) => {
        if (e.target && e.target instanceof Element) {
            e.target._bsModalShowPending = false;
        }
    }, true);
}

/**
 * Resolve target to an HTMLElement
 *
 * @param {string|HTMLElement} target
 * @returns {HTMLElement|null}
 */
export function getModalElement(target) {
    if (!target) {return null;}
    if (typeof target === 'string') {
        try {
            return document.querySelector(target);
        } catch (_) {
            return null;
        }
    }
    if (target instanceof Element) {
        return target;
    }
    return null;
}

/**
 * Show Bootstrap modal
 *
 * @param {string|HTMLElement} modalSelector - Selector or element for modal
 * @returns {object|null} Bootstrap Modal instance or null
 */
export function showModal(modalSelector) {
    const el = getModalElement(modalSelector);
    if (!el || typeof bootstrap === 'undefined' || !bootstrap.Modal) {
        return null;
    }

    const modal = typeof bootstrap.Modal.getOrCreateInstance === 'function'
        ? bootstrap.Modal.getOrCreateInstance(el)
        : new bootstrap.Modal(el);

    if (modal && typeof modal.show === 'function') {
        // Bootstrap ignores show() when already shown/transitioning (no events fire),
        // so only mark a show as pending when a real transition will start.
        if (!modal._isShown && !modal._isTransitioning) {
            el._bsModalShowPending = true;
        }
        modal.show();
    }
    return modal;
}

/**
 * Hide Bootstrap modal
 *
 * @param {string|HTMLElement} modalSelector - Selector or element for modal
 * @returns {object|null} Bootstrap Modal instance or null
 */
export function hideModal(modalSelector) {
    const el = getModalElement(modalSelector);
    if (!el || typeof bootstrap === 'undefined' || !bootstrap.Modal) {
        return null;
    }

    const modal = typeof bootstrap.Modal.getInstance === 'function'
        ? bootstrap.Modal.getInstance(el)
        : null;

    if (modal && typeof modal.hide === 'function') {
        modal.hide();
    }
    return modal;
}

/**
 * Hide Bootstrap modal and wait until it is fully hidden (transition completed).
 * If the modal is currently transitioning into shown state, it waits for `shown.bs.modal`
 * before calling `hide()`, ensuring Bootstrap's internal transition guards are satisfied.
 *
 * @param {string|HTMLElement} modalSelector - Selector or element for modal
 * @param {number} [timeoutMs=800] - Safety timeout in milliseconds (minimum 700ms)
 * @returns {Promise<void>}
 */
export async function hideModalAsync(modalSelector, timeoutMs = 800) {
    const el = getModalElement(modalSelector);
    if (!el) {return;}

    if (typeof bootstrap === 'undefined' || !bootstrap.Modal) {
        hideModal(el);
        return;
    }

    const modal = typeof bootstrap.Modal.getInstance === 'function'
        ? bootstrap.Modal.getInstance(el)
        : null;

    if (!modal) {
        return;
    }

    const safeTimeout = Math.max(timeoutMs, 700);

    // If modal is transitioning to shown or show is pending, wait for shown.bs.modal first
    const isShowTransitioning = Boolean(
        el._bsModalShowPending ||
        (modal._isTransitioning && !el.classList.contains('show')) ||
        (modal._isTransitioning && modal._isShown)
    );

    if (isShowTransitioning) {
        await new Promise((resolve) => {
            let done = false;
            const finish = () => {
                if (!done) {
                    done = true;
                    el.removeEventListener('shown.bs.modal', onShown);
                    el.removeEventListener('hidden.bs.modal', onHidden);
                    clearTimeout(timer);
                    resolve();
                }
            };
            const onShown = () => finish();
            const onHidden = () => finish();
            el.addEventListener('shown.bs.modal', onShown, { once: true });
            el.addEventListener('hidden.bs.modal', onHidden, { once: true });
            const timer = setTimeout(finish, safeTimeout);
        });
    }

    const isVisible = el.classList.contains('show') || Boolean(modal._isShown);
    if (!isVisible && !el._bsModalShowPending && !modal._isTransitioning) {
        if (typeof modal.hide === 'function') {
            modal.hide();
        }
        return;
    }

    return new Promise((resolve) => {
        let resolved = false;
        const done = () => {
            if (!resolved) {
                resolved = true;
                el._bsModalShowPending = false;
                el.removeEventListener('hidden.bs.modal', onHidden);
                clearTimeout(timer);
                resolve();
            }
        };

        const onHidden = () => done();
        el.addEventListener('hidden.bs.modal', onHidden, { once: true });

        const timer = setTimeout(done, safeTimeout);

        if (typeof modal.hide === 'function') {
            modal.hide();
        } else {
            done();
        }
    });
}

/**
 * Dispose Bootstrap modal instance
 *
 * @param {string|HTMLElement} modalSelector - Selector or element for modal
 */
export function disposeModal(modalSelector) {
    const el = getModalElement(modalSelector);
    if (!el || typeof bootstrap === 'undefined' || !bootstrap.Modal) {
        return;
    }

    const modal = typeof bootstrap.Modal.getInstance === 'function'
        ? bootstrap.Modal.getInstance(el)
        : null;

    if (modal && typeof modal.dispose === 'function') {
        modal.dispose();
    }
}

/**
 * Clean up modal backdrop and body state
 * Safely avoids destroying backdrop or body state if any modal is currently visible
 */
export function cleanupModalBackdrop() {
    if (typeof document === 'undefined') {return;}
    // Guard: do not remove backdrop if any modal is still visible
    if (document.querySelector('.modal.show')) {
        return;
    }
    const backdrops = document.querySelectorAll('.modal-backdrop');
    backdrops.forEach((backdrop) => backdrop.remove());
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('overflow');
    document.body.style.removeProperty('padding-right');
}
