/**
 * @jest-environment jsdom
 */

import {
  initializePasswordStrength,
  meterPasswordStrength,
  getUserInputDisallowedList,
  calculatePasswordStrength
} from '../../../../src/js/features/forms/password-strength.js';

describe('features/forms/password-strength', () => {
  beforeEach(() => {
    document.body.innerHTML = `
      <form id="profile-form">
        <input type="text" id="user_login" value="testuser" />
        <input type="password" id="password" name="password" value="" />
        <input type="password" id="rePassword" name="rePassword" value="" />
        <div id="password-strength" style="display: none;"></div>
        <input type="submit" id="submit" value="Submit" />
      </form>
    `;
  });

  afterEach(() => {
    delete globalThis.wp;
    delete globalThis.pwsL10n;
    delete globalThis.zxcvbn;
    jest.restoreAllMocks();
  });

  test('shows empty message when password is empty', () => {
    initializePasswordStrength();
    const pwd = document.getElementById('password');
    pwd.value = '';
    pwd.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));

    const strength = document.getElementById('password-strength');
    expect(strength.classList.contains('empty')).toBe(true);
    expect(strength.textContent).toBe('Empty');
    const submitBtn = document.querySelector('input[type=submit]');
    expect(submitBtn.disabled).toBe(true);
  });

  test('falls back to score 0 and disables submit when wp.passwordStrength.meter throws an exception', () => {
    globalThis.wp = {
      passwordStrength: {
        userInputDisallowedList: jest.fn(() => ['disallowed']),
        meter: jest.fn(() => {
          throw new Error('Meter calculation error');
        })
      }
    };

    initializePasswordStrength();
    const pwd = document.getElementById('password');
    const confirm = document.getElementById('rePassword');
    pwd.value = 'ValidPassword123!';
    confirm.value = 'ValidPassword123!';
    pwd.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));

    const strength = document.getElementById('password-strength');
    expect(strength.classList.contains('bad')).toBe(true);
    expect(strength.textContent).toBe('Bad');
    const submitBtn = document.querySelector('input[type=submit]');
    expect(submitBtn.disabled).toBe(true);
  });

  test('catches and continues when userInputDisallowedList throws an exception', () => {
    const errorSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
    globalThis.wp = {
      passwordStrength: {
        userInputDisallowedList: jest.fn(() => {
          throw new Error('Disallowed list error');
        }),
        meter: jest.fn(() => 4)
      }
    };

    initializePasswordStrength();
    const pwd = document.getElementById('password');
    const confirm = document.getElementById('rePassword');
    pwd.value = 'StrongPass123!';
    confirm.value = 'StrongPass123!';
    pwd.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));

    expect(errorSpy).toHaveBeenCalled();
    const strength = document.getElementById('password-strength');
    expect(strength.classList.contains('strong')).toBe(true);
    const submitBtn = document.querySelector('input[type=submit]');
    expect(submitBtn.disabled).toBe(false);
  });

  test('enables submit button when password score is 3 and confirm password is set', () => {
    globalThis.wp = {
      passwordStrength: {
        meter: jest.fn(() => 3)
      }
    };

    initializePasswordStrength();
    const pwd = document.getElementById('password');
    const confirm = document.getElementById('rePassword');
    pwd.value = 'GoodPassword123';
    confirm.value = 'GoodPassword123';
    pwd.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));

    const strength = document.getElementById('password-strength');
    expect(strength.classList.contains('good')).toBe(true);
    const submitBtn = document.querySelector('input[type=submit]');
    expect(submitBtn.disabled).toBe(false);
  });

  test('handles mismatch score 5 by adding short class and disabling submit button', () => {
    globalThis.wp = {
      passwordStrength: {
        meter: jest.fn(() => 5)
      }
    };

    initializePasswordStrength();
    const pwd = document.getElementById('password');
    const confirm = document.getElementById('rePassword');
    pwd.value = 'GoodPassword123';
    confirm.value = 'Different123';
    pwd.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));

    const strength = document.getElementById('password-strength');
    expect(strength.classList.contains('short')).toBe(true);
    expect(strength.textContent).toBe('Mismatch');
    const submitBtn = document.querySelector('input[type=submit]');
    expect(submitBtn.disabled).toBe(true);
  });

  describe('native calculatePasswordStrength and getUserInputDisallowedList', () => {
    test('getUserInputDisallowedList extracts words with 4+ characters from fields, document.title, and URL', () => {
      document.title = 'Tennis Tournament Page';
      const list = getUserInputDisallowedList();
      expect(list).toContain('testuser');
      expect(list).toContain('Tennis');
      expect(list).toContain('Tournament');
      expect(list).toContain('Page');
      expect(list.every((w) => w.length >= 4)).toBe(true);
    });

    test('calculatePasswordStrength returns 5 on password mismatch', () => {
      expect(calculatePasswordStrength('pass1', [], 'pass2')).toBe(5);
    });

    test('calculatePasswordStrength returns -1 when zxcvbn is not loaded', () => {
      expect(calculatePasswordStrength('password', [], 'password')).toBe(-1);
    });

    test('calculatePasswordStrength calls zxcvbn and returns its score', () => {
      globalThis.zxcvbn = jest.fn(() => ({ score: 3 }));
      const score = calculatePasswordStrength('GoodPass123!', ['word'], 'GoodPass123!');
      expect(score).toBe(3);
      expect(globalThis.zxcvbn).toHaveBeenCalledWith('GoodPass123!', ['word']);
    });

    test('calculates score natively and enables submit button using zxcvbn when wp is absent', () => {
      globalThis.zxcvbn = jest.fn(() => ({ score: 4 }));
      globalThis.pwsL10n = {
        empty: 'Empty',
        short: 'Short',
        bad: 'Weak',
        good: 'Medium',
        strong: 'Very Strong',
        mismatch: 'Mismatch'
      };

      initializePasswordStrength();
      const pwd = document.getElementById('password');
      const confirm = document.getElementById('rePassword');
      pwd.value = 'SuperSecret123!';
      confirm.value = 'SuperSecret123!';
      pwd.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));

      const strength = document.getElementById('password-strength');
      expect(strength.classList.contains('strong')).toBe(true);
      expect(strength.textContent).toBe('Very Strong');
      const submitBtn = document.querySelector('input[type=submit]');
      expect(submitBtn.disabled).toBe(false);
    });

    test('handles weak score natively with zxcvbn and keeps submit button disabled', () => {
      globalThis.zxcvbn = jest.fn(() => ({ score: 1 }));

      initializePasswordStrength();
      const pwd = document.getElementById('password');
      const confirm = document.getElementById('rePassword');
      pwd.value = '1234';
      confirm.value = '1234';
      pwd.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));

      const strength = document.getElementById('password-strength');
      expect(strength.classList.contains('bad')).toBe(true);
      const submitBtn = document.querySelector('input[type=submit]');
      expect(submitBtn.disabled).toBe(true);
    });
  });
});
