---
sessionId: session-261218-182953-wu8n
---

# Requirements

### Overview & Goals
Audit item **N-11** (§5, `docs/ddd-architecture-audit-2026-12-16.md`): add strict rule `all.no_wp_redirect` banning `wp_redirect` in `src/php`, and replace the 2 sites in `Portal_Page_Router.php` (lines 103-104 and 144-145) with `wp_safe_redirect` + termination. Violations 2 → 0, no baseline entries.

### Scope
- In: new rule, positive/negative rule tests, router fix, router unit test, audit doc status update.
- Out: N-16 (`Activator::add_option`), other redirect refactors.

### Functional Requirements
- Router redirects via `wp_safe_redirect( $url, 302 )` then `$this->terminate()` (existing pattern).
- Rule is strict and fails on any `wp_redirect(` call in `src/php`.

# Technical Design

### Current Implementation
`Portal_Page_Router.php` (`src/php/Infrastructure/Wordpress/Portal/`) calls `wp_redirect()` inside `if ( function_exists( 'wp_redirect' ) )` guards for the `competitions` section and for non-ported sections, then calls `terminate()`. Rules live in `tests/Architecture/Rules/Layer_Rules.php`; `all.no_extract` is a template (`Rule_Kind::FORBIDDEN_FUNCTION_CALL`, `[ 'extract' ]`, `Rule_Mode::STRICT`, scope `self::SRC`).

### Proposed Changes
- Append `all.no_wp_redirect` to `Layer_Rules.php` modelled on `all.no_extract`, with function list `[ 'wp_redirect' ]`, strict, remediation: use `wp_safe_redirect()` then exit.
- In the router replace both guarded calls with `wp_safe_redirect( $url, 302 )` (keep guard only if tests need it; the guard string is not a call). Keep `terminate()`.
- Add a positive/negative case to `tests/Architecture/Support_Test/Layer_Rules_Test.php` (like the `all.no_extract` yield, plus `wp_safe_redirect` negative) and add the id to the rule count/lists if asserted.
- Check `tests/wp-stubs.php` has `wp_safe_redirect` (WordPress stub only); add a router unit test asserting the safe redirect and termination.
- Update audit doc N-11 as delivered and guideline rule counts (68 rules, 64 strict) where documented.

### Risks
- `wp_safe_redirect` rejects off-host URLs; `admin_url` and `get_url` are same-host, so fine. If admin host differs, add `allowed_redirect_hosts` is not needed here.
- Rule's `function_exists('wp_redirect')` fallback detection may flag the guard; remove guards.

# Testing

- `./vendor/bin/phpunit --testsuite Architecture` green, baseline unchanged (`Baseline_Integrity_Test`).
- Run router test and `Layer_Rules_Test`.
- `composer phpcs -- <touched files>` and `composer phpstan`.

# Delivery Steps

### ✓ Step 1: Add all.no_wp_redirect strict rule with tests
Rule exists and is proven by positive/negative snippets.

- Append `all.no_wp_redirect` to `tests/Architecture/Rules/Layer_Rules.php` (FORBIDDEN_FUNCTION_CALL, strict, scope `src/php`).
- Add positive and negative cases to `tests/Architecture/Support_Test/Layer_Rules_Test.php`.
- Confirm the rule initially reports exactly the 2 router sites.

### ✓ Step 2: Replace wp_redirect in Portal_Page_Router
Router uses wp_safe_redirect and terminates; the rule passes with zero violations.

- Edit both sites in `Portal_Page_Router.php` (competitions and non-ported fallback), removing `function_exists('wp_redirect')` guards.
- Add/update a router unit test (with `terminate()` override and stub) asserting the safe redirect and exit.
- Run Architecture suite, router tests, phpcs and phpstan.

### ✓ Step 3: Update audit documentation
Docs reflect N-11 delivered.

- Mark N-11 as delivered in `docs/ddd-architecture-audit-2026-12-16.md`.
- Update rule counts (68 rules, 64 strict) in the audit and development guidelines where stated.