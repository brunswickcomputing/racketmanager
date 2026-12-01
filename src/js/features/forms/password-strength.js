// password-strength.js
// Native password-strength meter supporting zxcvbn and standard localized strings without jQuery.

/**
 * Builds an array of words that should be penalized.
 * Based on user input fields and page metadata (matching WordPress core semantics).
 *
 * @returns {string[]} Array of disallowed words
 */
export function getUserInputDisallowedList() {
  const rawValues = [];
  if (typeof document !== 'undefined') {
    if (document.title) rawValues.push(document.title);
    if (document.URL) rawValues.push(document.URL);
    const userInputFields = [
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
    for (const fieldId of userInputFields) {
      const field = document.getElementById(fieldId);
      if (field) {
        if (field.defaultValue) rawValues.push(field.defaultValue);
        if (field.value) rawValues.push(field.value);
      }
    }
  }

  let disallowedList = [];
  for (const raw of rawValues) {
    if (raw) {
      const words = raw.replace(/\W/g, ' ').split(/\s+/);
      disallowedList = disallowedList.concat(words);
    }
  }

  return disallowedList.filter((value, index, self) => {
    return value && value.length >= 4 && self.indexOf(value) === index;
  });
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

export function meterPasswordStrength(pwdEl, confirmPwdEl, strengthStatusEl, submitBtnEl, blacklistedWords) {
  const pwd = pwdEl?.value || '';
  const confirmPwd = confirmPwdEl?.value || '';

  // extend the blacklisted words array with those from the site data
  let words = Array.isArray(blacklistedWords) ? [...blacklistedWords] : [];
  try {
    if (globalThis.wp && wp.passwordStrength && typeof wp.passwordStrength.userInputDisallowedList === 'function') {
      words = words.concat(wp.passwordStrength.userInputDisallowedList());
    } else {
      words = words.concat(getUserInputDisallowedList());
    }
  } catch (e) { console.error(e); }

  let submitBtns;
    if (submitBtnEl instanceof NodeList || Array.isArray(submitBtnEl)) {
        submitBtns = submitBtnEl
            ? Array.from(submitBtnEl)
            : [];
    } else {
        submitBtns = submitBtnEl
            ? [submitBtnEl]
            : [];
    }

  // every time a letter is typed, reset the submit button and the strength meter status
  for (const btn of submitBtns) {
    if (btn) {
      btn.disabled = true;
      btn.setAttribute('disabled', 'disabled');
    }
  }

  if (strengthStatusEl) {
    strengthStatusEl.classList.remove('empty', 'short', 'bad', 'good', 'strong');
  }

  const passwordStrengthContainer = document.querySelector('#password-strength');
  if (passwordStrengthContainer) {
    passwordStrengthContainer.style.display = '';
  }

  const t = (globalThis.pwsL10n || {
    empty: "Empty",
    short: "Too short",
    bad: "Bad",
    good: "Good",
    strong: "Strong",
    mismatch: "Mismatch"
  });

  if (!pwd) {
    if (strengthStatusEl) {
      strengthStatusEl.classList.add('empty');
      strengthStatusEl.innerHTML = t.empty;
    }
    return 0;
  }

  // calculate the password strength
  let pwdStrength = 0;
  try {
    if (globalThis.wp && wp.passwordStrength && typeof wp.passwordStrength.meter === 'function') {
      pwdStrength = wp.passwordStrength.meter(pwd, words, confirmPwd);
    } else {
      pwdStrength = calculatePasswordStrength(pwd, words, confirmPwd);
    }
  } catch (_) {
    // Fail-safe: if password meter throws, fall back to default score 0 (weak) to keep submission disabled
  }

  let statusClass;
  let statusText;

  // check the password strength
  switch (pwdStrength) {
    case 2:
      statusClass = 'bad';
      statusText = t.bad;
      break;
    case 3:
      statusClass = 'good';
      statusText = t.good;
      break;
    case 4:
      statusClass = 'strong';
      statusText = t.strong;
      break;
    case 5:
      statusClass = 'short';
      statusText = t.mismatch;
      break;
    default:
      statusClass = 'bad';
      statusText = t.bad;
  }

  if (strengthStatusEl) {
    strengthStatusEl.classList.add(statusClass);
    strengthStatusEl.innerHTML = statusText;
  }

  // set the status of the submit button
  if ((4 === pwdStrength || 3 === pwdStrength) && '' !== (confirmPwd || '').trim()) {
    for (const btn of submitBtns) {
      if (btn) {
        btn.disabled = false;
        btn.removeAttribute('disabled');
      }
    }
  }

  return pwdStrength;
}

function handlePasswordKeyup(e) {
  const target = e.target?.closest?.('input[name="password"], input[name="rePassword"]') ||
    (e.target?.matches?.('input[name="password"], input[name="rePassword"]') ? e.target : null);
  if (!target) return;

  const pwdEl = document.querySelector('#password');
  const confirmPwdEl = document.querySelector('#rePassword');
  const strengthStatusEl = document.querySelector('#password-strength');
  const submitBtns = target.form
    ? target.form.querySelectorAll('input[type="submit"], button[type="submit"]')
    : document.querySelectorAll('input[type="submit"], button[type="submit"]');
  const userLogin = document.querySelector('#user_login')?.value || '';

  meterPasswordStrength(
    pwdEl,
    confirmPwdEl,
    strengthStatusEl,
    submitBtns,
    ['admin', 'happy', 'hello', '1234', userLogin]
  );
}

export function initializePasswordStrength() {
  document.removeEventListener('keyup', handlePasswordKeyup);
  document.addEventListener('keyup', handlePasswordKeyup);
}
