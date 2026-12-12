// password-strength.js
// Native password-strength meter supporting zxcvbn and standard localised strings without jQuery.

const USER_INPUT_FIELDS = [
    'user_login',
    'first_name',
    'last_name',
    'nickname',
    'display_name',
    'email',
    'url',
    'description',
    'weblog_title',
    'admin_email',
];

const MIN_WORD_LENGTH = 4;

/**
 * Builds an array of words that should be penalised.
 * Based on user input fields and page metadata (matching WordPress core semantics).
 *
 * @returns {string[]} Array of disallowed words
 */
export function getUserInputDisallowedList() {
    if (typeof document === 'undefined') {
        return [];
    }

    const rawValues = [
        document.title,
        document.URL,
        ...USER_INPUT_FIELDS.flatMap((id) => {
            const field = document.getElementById(id);
            return field ? [field.defaultValue, field.value] : [];
        }),
    ];

    const words = rawValues
        .filter(Boolean)
        .flatMap((raw) => raw.replace(/\W/g, ' ').split(/\s+/))
        .filter((word) => word.length >= MIN_WORD_LENGTH);

    return [...new Set(words)];
}

/**
 * Determines the strength of a given password natively without jQuery.
 * Matches WordPress core wp.passwordStrength.meter semantics:
 * - Returns 5 if password and confirm password mismatch
 * - Returns -1 if zxcvbn is undefined
 * - Returns zxcvbn(password, disallowedList).score (0 to 4)
 *
 * @param {string} password - Subject password
 * @param {Array} [disallowedList=[]] - Disallowed words
 * @param {string} [confirmPassword=''] - Confirm password
 * @returns {number} Score from -1 to 5
 */
export function calculatePasswordStrength(password, disallowedList = [], confirmPassword = '') {
  let disallowed;
    if (disallowedList) {
        disallowed = Array.isArray(disallowedList)
            ? disallowedList
            : [String(disallowedList)];
    } else {
        disallowed = Array.isArray(disallowedList)
            ? disallowedList
            : [];
    }

  if (password !== confirmPassword && confirmPassword && confirmPassword.length > 0) {
    return 5;
  }

  if (typeof globalThis.zxcvbn !== 'function') {
    return -1;
  }

  try {
    const result = globalThis.zxcvbn(password, disallowed);
    return typeof result?.score === 'number' ? result.score : -1;
  } catch {
    return -1;
  }
}

const DEFAULT_PWS_L10N = Object.freeze({
    empty: 'Empty',
    short: 'Too short',
    bad: 'Bad',
    good: 'Good',
    strong: 'Strong',
    mismatch: 'Mismatch'
});

const STRENGTH_CLASSES = ['empty', 'short', 'bad', 'good', 'strong'];

function normalizeElements(elements) {
    if (!elements) {
        return [];
    }
    if (elements instanceof NodeList || Array.isArray(elements)) {
        return Array.from(elements);
    }
    return [elements];
}

function setButtonsDisabled(buttons, disabled) {
    for (const btn of buttons) {
        if (btn) {
            btn.disabled = disabled;
            if (disabled) {
                btn.setAttribute('disabled', 'disabled');
            } else {
                btn.removeAttribute('disabled');
            }
        }
    }
}

function getDisallowedWords(blacklistedWords) {
    let words = Array.isArray(blacklistedWords) ? [...blacklistedWords] : [];
    try {
        if (globalThis.wp?.passwordStrength && typeof wp.passwordStrength.userInputDisallowedList === 'function') {
            words = words.concat(wp.passwordStrength.userInputDisallowedList());
        } else {
            words = words.concat(getUserInputDisallowedList());
        }
    } catch (e) {
        console.error(e);
    }
    return words;
}

function calculateScore(pwd, words, confirmPwd) {
    try {
        if (globalThis.wp?.passwordStrength && typeof wp.passwordStrength.meter === 'function') {
            return wp.passwordStrength.meter(pwd, words, confirmPwd);
        }
        return calculatePasswordStrength(pwd, words, confirmPwd);
    } catch (error_) {
        // Fall back to score 0 (weak/invalid) if password strength calculation fails.
        return 0;
    }
}

function getStatusDetails(score, l10n) {
    switch (score) {
        case 3:
            return { statusClass: 'good', statusText: l10n.good };
        case 4:
            return { statusClass: 'strong', statusText: l10n.strong };
        case 5:
            return { statusClass: 'short', statusText: l10n.mismatch };
        case 2:
        default:
            return { statusClass: 'bad', statusText: l10n.bad };
    }
}

function updateStrengthStatusUI(element, statusClass, statusText) {
    if (!element) {
        return;
    }
    element.classList.remove(...STRENGTH_CLASSES);
    if (statusClass) {
        element.classList.add(statusClass);
    }
    if (statusText !== undefined) {
        element.innerHTML = statusText;
    }
}

export function meterPasswordStrength(pwdEl, confirmPwdEl, strengthStatusEl, submitBtnEl, blacklistedWords) {
    const pwd = pwdEl?.value || '';
    const confirmPwd = confirmPwdEl?.value || '';
    const submitButtons = normalizeElements(submitBtnEl);
    const l10n = globalThis.pwsL10n || DEFAULT_PWS_L10N;

    setButtonsDisabled(submitButtons, true);
    updateStrengthStatusUI(strengthStatusEl);

    const passwordStrengthContainer = document.querySelector('#password-strength');
    if (passwordStrengthContainer) {
        passwordStrengthContainer.style.display = '';
    }

    if (!pwd) {
        updateStrengthStatusUI(strengthStatusEl, 'empty', l10n.empty);
        return 0;
    }

    const words = getDisallowedWords(blacklistedWords);
    const pwdStrength = calculateScore(pwd, words, confirmPwd);
    const { statusClass, statusText } = getStatusDetails(pwdStrength, l10n);

    updateStrengthStatusUI(strengthStatusEl, statusClass, statusText);

    const isPasswordAcceptable = (pwdStrength === 3 || pwdStrength === 4) && confirmPwd.trim() !== '';
    if (isPasswordAcceptable) {
        setButtonsDisabled(submitButtons, false);
    }

    return pwdStrength;
}

function handlePasswordKeyup(e) {
  const target = e.target?.closest?.('input[name="password"], input[name="rePassword"]') ||
    (e.target?.matches?.('input[name="password"], input[name="rePassword"]') ? e.target : null);
  if (!target) {return;}

  const pwdEl = document.querySelector('#password');
  const confirmPwdEl = document.querySelector('#rePassword');
  const strengthStatusEl = document.querySelector('#password-strength');
  const submitButtons = target.form
    ? target.form.querySelectorAll('input[type="submit"], button[type="submit"]')
    : document.querySelectorAll('input[type="submit"], button[type="submit"]');
  const userLogin = document.querySelector('#user_login')?.value || '';

  meterPasswordStrength(
    pwdEl,
    confirmPwdEl,
    strengthStatusEl,
    submitButtons,
    ['admin', 'happy', 'hello', '1234', userLogin]
  );
}

export function initializePasswordStrength() {
  document.removeEventListener('keyup', handlePasswordKeyup);
  document.addEventListener('keyup', handlePasswordKeyup);
}
