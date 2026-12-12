/**
 * Reset Match Scores - Modularized
 * Mirrors legacy Racketmanager.resetMatchScores behaviour.
 */
import { SetCalculator } from './set-calculator.js';

/**
 * Reset all inputs and UI classes for a given container
 * @param {HTMLElement|Element|string} container - Element or selector for the container
 */
export function resetScoresInContainer(container) {
  const containerEl = typeof container === 'string' ? document.querySelector(container) : container;
  if (!containerEl) {return;}

  // Reset inputs
  const inputs = containerEl.querySelectorAll('input, select, textarea');
  inputs.forEach((el) => {
    switch (el.type) {
      case 'password':
      case 'text':
      case 'textarea':
      case 'file':
      case 'date':
      case 'number':
      case 'tel':
      case 'email':
        el.value = '';
        // Trigger blur/SetCalculator if needed
        if (typeof SetCalculator === 'function' && el.id?.includes('_player')) {
          SetCalculator(el);
        }
        break;
      case 'select-one':
      case 'select-multiple':
        el.value = '0';
        break;
      case 'checkbox':
      case 'radio':
        el.checked = false;
        break;
      default:
        break;
    }
  });

  // Clear messages and status classes
  containerEl.querySelectorAll('.match__message').forEach((el) => {
    el.classList.remove('match-warning');
    el.classList.add('d-none');
    el.innerHTML = '';
  });
  containerEl.querySelectorAll('.match__status').forEach((el) => {
    el.classList.remove('winner', 'loser', 'tie');
    el.innerHTML = '';
  });
  containerEl.querySelectorAll('.winner').forEach((el) => el.classList.remove('winner'));
  containerEl.querySelectorAll('.loser').forEach((el) => el.classList.remove('loser'));
  containerEl.querySelectorAll('.tie').forEach((el) => el.classList.remove('tie'));

  // Also clear any validation error classes
  containerEl.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
  containerEl.querySelectorAll('.input-validation-error').forEach((el) => el.classList.remove('input-validation-error'));
  containerEl.querySelectorAll('.match-points.tie-break').forEach((el) => {
    el.style.display = 'none';
  });
  containerEl.querySelectorAll('[name^="match_status"]').forEach((el) => {
    el.value = '';
  });
  containerEl.querySelectorAll('.match-points__cell-input--won').forEach((el) => el.classList.remove('match-points__cell-input--won'));
}

/**
 * Reset all inputs and UI classes for a given form id
 * @param {string} formId - id of the form element (without #)
 */
export function resetMatchScoresByFormId(formId) {
  if (!formId) {return;}
  resetScoresInContainer('#' + formId);
}

let resetMatchScoresInitialized = false;

function handleResetMatchScoresClick(e) {
  if (!e?.target || typeof e.target.closest !== 'function') {return;}
  const link = e.target.closest('[data-action="reset-match-scores"]');
  if (!link) {return;}
  if (typeof e.preventDefault === 'function') {e.preventDefault();}

  const formId = link.dataset.formId;
  if (formId) {
    resetMatchScoresByFormId(formId);
    return;
  }

  const rubberId = link.dataset.rubberId;
  if (rubberId) {
    const rubberContainer = document.querySelector(`#rubber-${rubberId}`);
    if (rubberContainer) {
      resetScoresInContainer(rubberContainer);
    }
  }
}

/**
 * Initialise delegated handler for reset links/buttons
 */
export function initializeResetMatchScores() {
  if (!resetMatchScoresInitialized && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('click', handleResetMatchScoresClick);
    resetMatchScoresInitialized = true;
  }
}
