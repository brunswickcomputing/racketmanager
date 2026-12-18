---
sessionId: session-261218-223614-gqjh
---

# Requirements

### Overview & Goals
Audit item N-16 (§5 leftovers): `src/php/Activator.php:40` calls `add_option('racketmanager', $options, '', 'yes')`. The third parameter is the deprecated `$deprecated` argument. Change it to the 3-argument form with autoload `false`.

### Scope
- In: the single call in `Activator.php`, a regression test, and audit doc status update.
- Out: redirects (done in N-11), any other §5 leftovers, and changes to option contents.

### Functional Requirements
- `add_option( 'racketmanager', $options, false )` is called (autoload false).
- Behaviour on activation is otherwise unchanged. `add_option` still does nothing if the option already exists.
- Autoload `false` is intended by the audit. Existing installs keep their stored autoload value.

# Technical Design

### Current Implementation
`Activator.php:40` is the only `add_option` call under `src/php`. It passes `''` as the deprecated argument and `'yes'` as autoload.

### Proposed Changes
- Replace the call with `add_option( 'racketmanager', $options, '', false )`? No. Use the true 3-argument signature: `add_option( 'racketmanager', $options, false )`. WordPress's signature is `add_option( $option, $value, $deprecated, $autoload )`, so the 3-argument form would set `$deprecated` to false. Use `add_option( 'racketmanager', $options, '', false )` or `autoload: false` as a named argument, whichever the audit wording accepts. Prefer the named-argument form `add_option( 'racketmanager', $options, autoload: false )`, which avoids passing the deprecated parameter. Verify against the installed WordPress stubs that the parameter is named `$autoload`.
- Keep the change inside the existing Activator style and run `composer phpcs -- src/php/Activator.php`.
- Update the N-16 row and the §5 leftovers row in `docs/ddd-architecture-audit-2026-12-16.md` to Delivered.

### Risks
- The Activator is a static legacy class and may be hard to unit test. If so, assert the call via a stubbed `add_option` that records its arguments in a test.

# Testing

### Validation Approach
- Add a unit test in `tests/Unit/` that runs the activation path with a recording `add_option` stub and asserts autoload is `false` and the deprecated argument is not used. If the stubs can't support this, use a source-level assertion.
- Run `./vendor/bin/phpunit` (including the Architecture suite) and confirm no baseline changes.
- Run `composer phpcs -- src/php/Activator.php` and `composer phpstan`.

# Delivery Steps

### ✓ Step 1: Update Activator add_option call
Activator no longer passes the deprecated argument and registers the option with autoload false.

- Edit `src/php/Activator.php:40` to use the autoload-false form without the deprecated empty-string argument.
- Confirm the parameter name in the WordPress stubs and signature.
- Run `composer phpcs -- src/php/Activator.php` and `composer phpstan`.

### ✓ Step 2: Add regression test and update audit doc
The change is covered by a test and the audit marks N-16 as delivered.

- Add a unit test under `tests/Unit/` asserting the `add_option` arguments.
- Run the full `./vendor/bin/phpunit` suite and check the baselines are unchanged.
- Mark N-16 and the §5 leftovers row as Delivered in `docs/ddd-architecture-audit-2026-12-16.md`.