/**
 * Match Header Refresh - Modularized
 * Provides a helper to refresh the match header HTML via AJAX.
 */

import { getAjaxUrl, getAjaxNonce } from '../../config/ajax-config.js';
import { handleAjaxError } from '../ajax/handle-ajax-error.js';
import { fetchWithTelemetry } from '../telemetry/index.js';
import { destroyAutocompletesInContainer } from '../autocomplete/autocomplete-helpers.js';
import { dispatchContentLoaded } from '../../utils/dom-utils.js';

const MATCH_HEADER_CONTAINER = '#match-header';

/**
 * Refresh the match header markup from server
 * @param {number|string} matchId
 * @param {boolean} editMode
 */
export async function matchHeader(matchId, editMode = false) {
  const container = document.querySelector(MATCH_HEADER_CONTAINER);
  if (container && 'value' in container) {
    container.value = '';
  }

  // Safeguard: preserve modals if nested inside #match-header before emptying
  document.querySelectorAll('#matchModal, #scoreModal').forEach((modal) => {
    if (modal.parentElement && modal.parentElement !== document.body) {
      document.body.appendChild(modal);
    }
  });

  const errorField = document.querySelector('#headerResponse');
  const errorTextField = document.querySelector('#headerResponseText');

  const params = new URLSearchParams();
  params.set('match_id', String(matchId));
  params.set('edit_mode', String(editMode));
  params.set('action', 'racketmanager_update_fixture_header');
  params.set('security', getAjaxNonce());

  try {
    const res = await fetchWithTelemetry(getAjaxUrl(), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: params.toString(),
    });

    const data = await res.json().catch(() => null);

    if (!res.ok || (data && data.success === false)) {
      handleAjaxError(data || { status: res.status, statusText: res.statusText }, errorTextField || '#headerResponseText', errorField || '#headerResponse');
      if (errorField) {
        errorField.style.display = '';
      }
    } else {
      if (container) {
        destroyAutocompletesInContainer(container);
        container.innerHTML = data?.data || '';
        dispatchContentLoaded(container);
        container.style.display = '';
      }
    }
  } catch (err) {
    handleAjaxError(err, errorTextField || '#headerResponseText', errorField || '#headerResponse');
    if (errorField) {
      errorField.style.display = '';
    }
  } finally {
    if (container) {
      container.style.display = '';
    }
  }
}
