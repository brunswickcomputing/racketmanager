---
sessionId: session-261216-235657-qubu
---

# Requirements

### Goal
Deliver audit N-3 (APP-8 / APP-4, `docs/ddd-architecture-audit-2026-12-16.md`): `Application/Login/Services/Auth_Service.php` calls no WordPress functions or classes directly.

### Acceptance
- 16 non-translation WP function occurrences in `Auth_Service` become 0 (`wp_generate_password`, `wp_insert_user`, `is_wp_error`, `wp_new_user_notification`, `is_email`, `username_exists`, `email_exists`, `count_users`, `get_password_reset_key`, `home_url` x4, `admin_url` x2, `user_can` x2, `wp_validate_redirect`). The 2 `__()` calls stay (N-4/N-6).
- `application.no_wordpress_classes` baseline (2 keys / 3 occurrences, all `WP_User` in `Auth_Service`) goes to 0 and the rule flips to STRICT in `tests/Architecture/Rules/Layer_Rules.php`.
- `count_users` and `get_password_reset_key` leave Application.
- No new baseline entries. Baselines are regenerated only after the debt is removed, using `RM_ARCH_UPDATE_BASELINE=1`.
- Login, registration, password-reset and email behaviour is unchanged.
- No new rule is added (per the audit).

### Out of scope
`__()` translation calls (N-4/N-6), N-5 and N-12.

# Technical Design

### Current state
`Auth_Service` is a `readonly` class with `Site_Info_Interface`, `Current_User_Interface` and `?Template_Renderer_Interface`. It is used by `Infrastructure/Wordpress/Auth/{Auth_Email_Filter_Adapter,Password_Reset_Action_Adapter,Login_Action_Adapter}` and is wired in `Services/Container/Providers/Core_Service_Provider.php`. Its public methods take `WP_User` and `object` values from WordPress filters.

### Proposed ports (Application/Login/Ports/ or Application/Ports/)
- `User_Account_Gateway_Interface`:
  - `is_valid_email(string): bool`
  - `account_exists(string $email): bool`
  - `generate_password(): string`
  - `create_user(New_User_Data): int`. It throws `Validation_Failed_Exception` or `Database_Operation_Exception` and translates `WP_Error` inside the adapter.
  - `notify_new_user(int $id): void`
  - `total_user_count(): int`
  - `create_password_reset_key(int $user_id): string`
- `Redirect_Gateway_Interface`: `home_url()`, `admin_url()`, `validate_redirect(string $url, string $fallback)`. Alternatively these go into the existing `Site_Info_Interface` (decide when implementing; prefer a new narrow port).
- Capability check: use `Current_User_Interface`, or add `User_Capability_Interface::user_can(int $user_id, string $cap)`.
- Value objects: `New_User_Data` (readonly DTO). Account views are passed as scalars (`user_id`, `user_login`, `display_name`) instead of `WP_User`.

### Adapters
Implement them in `Infrastructure/Wordpress/Auth/` (e.g. `Wp_User_Account_Gateway`, `Wp_Redirect_Gateway`). Bind each `Interface::class => Impl::class` in `Core_Service_Provider`.

### Changes to Auth_Service and its callers
- Replace every WordPress call with port calls.
- Change signatures to take scalar/DTO values instead of `WP_User` and `object`: `format_new_user_notification_email`, `format_new_user_notification_email_admin`, `evaluate_redirect_after_login`, `get_logged_in_redirect_url`.
- The three `Infrastructure/Wordpress/Auth` adapters map `WP_User` to scalars at the boundary.
- Make constructor params required (no fallback construction).

### Risks
- Filter hook argument shapes must be preserved in the adapters.
- Tests use stubs: do not add `Racketmanager\*` stubs to `tests/wp-stubs.php`.
- Keep the `phpcs` ignore comments accurate, and run `composer phpcs`/`phpstan` on touched files.

# Testing

- New unit tests for `Auth_Service` with mocked ports. They cover: invalid email, existing account, db error, validation error, success; redirect logic for admin and non-admin users, `password-reset` redirects and an invalid redirect; email formatting with reset key and user count.
- Adapter tests for the `WP_Error` to exception mapping.
- Run `./vendor/bin/phpunit` (including `--testsuite Architecture`) and confirm that `application.no_wordpress_classes` is strict.
- Confirm that the `no_wordpress_functions` baseline has no `Auth_Service` non-translation keys. Regenerating the baseline twice must produce no diff.
- Run `composer phpcs -- <files>` and `composer phpstan`.

# Delivery Steps

### ✓ Step 1: Define ports and WordPress adapters
Ports and WP adapters exist, are bound in the container and are unit-tested.

- Add `User_Account_Gateway_Interface`, a redirect/URL port, a capability port (or reuse `Current_User_Interface`) and the `New_User_Data` DTO.
- Implement them in `Infrastructure/Wordpress/Auth/`. Translate `WP_Error` to `Validation_Failed_Exception` or `Database_Operation_Exception`.
- Bind the ports in `Core_Service_Provider`.
- Add adapter unit tests.

### ✓ Step 2: Refactor Auth_Service registration and email flows
Registration and email formatting use only ports and scalars.

- Replace the calls to `wp_insert_user`, `is_email`, `username_exists`, `email_exists`, `wp_generate_password` and `wp_new_user_notification` with `User_Account_Gateway_Interface` calls.
- Replace `count_users` and `get_password_reset_key` with port calls.
- Remove `WP_User` and `object` parameters.
- Update `Auth_Email_Filter_Adapter` and the other callers to map values at the boundary.
- Add unit tests.

### ✓ Step 3: Refactor redirect logic and flip guardrails
`Auth_Service` has zero direct WordPress calls and the ratchet rule is strict.

- Move `home_url`, `admin_url`, `user_can` and `wp_validate_redirect` behind the ports in `evaluate_redirect_after_login` and `get_logged_in_redirect_url`.
- Update `Login_Action_Adapter` and `Password_Reset_Action_Adapter`.
- Regenerate `tests/Architecture/baseline.json` with `RM_ARCH_UPDATE_BASELINE=1` and check it is idempotent.
- Flip `application.no_wordpress_classes` to `Rule_Mode::STRICT`.
- Run the full PHPUnit suite, phpcs and phpstan.
- Update the N-3 status in the audit doc.