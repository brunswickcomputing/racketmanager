/**
 * Admin functions entrypoint: initializes UI components, form validation,
 * and exposes activaTab on window.Racketmanager namespace.
 *
 * @module admin/functions
 */

import { initAdminUI } from './features/ui';
import { initTeamValidation, initTeamAutocomplete } from './features/forms';

function activaTab(tab) {
    if (!tab || typeof document === 'undefined') {
        return;
    }
    const selector = `.navbar-nav button[data-bs-target="#${tab}"], .nav-tabs button[data-bs-target="#${tab}"], .nav-pills button[data-bs-target="#${tab}"]`;
    const buttons = document.querySelectorAll(selector);
    const bs = typeof window !== 'undefined' ? window.bootstrap : null;

    buttons.forEach((btn) => {
        if (bs && bs.Tab) {
            if (typeof bs.Tab.getOrCreateInstance === 'function') {
                bs.Tab.getOrCreateInstance(btn).show();
            } else if (typeof bs.Tab === 'function') {
                new bs.Tab(btn).show();
            }
        } else if (typeof btn.click === 'function') {
            btn.click();
        }
    });
}

if (typeof window !== 'undefined') {
    window.Racketmanager = window.Racketmanager || {};
    window.Racketmanager.activaTab = activaTab;
}

function onReady() {
    initAdminUI();
    if (typeof document !== 'undefined') {
        initTeamValidation(document);
    }
    initTeamAutocomplete();
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', onReady);
    } else {
        onReady();
    }
}
