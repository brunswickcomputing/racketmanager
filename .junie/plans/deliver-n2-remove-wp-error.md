---
sessionId: session-261216-181943-14x8
---

# Requirements

### Overview & Goals
Deliver roadmap item **N-2 (APP-8)** from `docs/ddd-architecture-audit-2026-12-16.md`: remove `WP_Error` from `Services/`, `Admin/` and `Admin.php`, replacing it with typed exceptions, and guard it with a new strict rule.

### Scope
In: `Tournament_Service` (`add_tournament`, `save_tournament`, `update_tournament`, `set_tournament_information`, private `validate_tournament()` around lines 517/533, and the `is_wp_error` use near line 470), `Season_Service::create_season`, `Admin::schedule_player_ratings` (`bool|WP_Error`, 2 producers). Consumers: `Season_Action_Dispatcher:69`, `Tournament_Action_Dispatcher:72,106`, `Tournament_Information_Action_Dispatcher:61`, `Tournament_Admin_Controller:130,323,331`. New rule `services.no_wp_error` (strict).
Out: `Player_Service:550` `is_wp_error(wp_schedule_event)` (legitimate); `Auth_Service` (N-3); `return false` cleanup elsewhere.

### Acceptance
- `grep -rnw "WP_Error" src/php/Services src/php/Admin src/php/Admin.php` returns 0, including docblocks and `use` imports.
- Rule `services.no_wp_error` strict with zero baseline entries.
- User-visible validation messages and redirects unchanged.
- Architecture suite, Unit suite, phpcs on touched files and phpstan (no baseline additions) pass.

# Technical Design

### Current Implementation
Services return `WP_Error` carrying field-keyed validation errors; Action dispatchers and `Tournament_Admin_Controller` test `is_wp_error` and pass `WP_Error $error` into view-model/redirect code. Inventory in `docs/wp-error-inventory-app-8.md`.

### Key Decisions
- Reuse an existing validation exception if one exists in the repo (search `Domain/**/Exceptions` and `Services` for `*_Validation_Exception`); otherwise add `Domain/Shared/Exceptions/Validation_Exception` (or tournament-context equivalent) holding `array<string,string> $errors` (field => message) and a general message. Domain stays WordPress-free.
- Services throw; the driving adapter (dispatcher/controller) catches and converts to the same error-array/flash data it previously extracted from `WP_Error`. No `WP_Error` crosses a service boundary.
- `schedule_player_ratings` throws a typed exception on scheduling failure; callers in `Admin.php` consumers catch it.
- `services.no_wp_error` added to `tests/Architecture/Rules/Layer_Rules.php`: strict, scope `Services/` (incl. `Services/Admin/`), AST scan for any `WP_Error` class reference (`new`, type hint, `instanceof`, `use`), not the `is_wp_error()` function. Add positive/negative snippets to `tests/Architecture/Support_Test/Layer_Rules_Test.php`. `Admin.php` and `Admin/Controllers/` are covered by the grep only.

### Risks
- Behaviour regression in error display: preserve the message/field mapping; cover with unit tests for each dispatcher/controller.
- `validate_tournament()` bool|WP_Error: callers must switch to try/catch consistently.
- Rule must not match `is_wp_error` or `Player_Service`.

# Testing

### Validation
- Update unit tests for `Tournament_Service`, `Season_Service`, the three dispatchers, `Tournament_Admin_Controller` and `Admin` to assert exceptions/handled errors instead of `WP_Error`.
- `./vendor/bin/phpunit --testsuite Architecture` and `Unit`; `composer phpstan`; `composer phpcs -- <touched files>`.
- Run the grep acceptance command.
- Edge: valid input unchanged; multiple field errors all surfaced; scheduling failure path.

# Delivery Steps

### ✓ Step 1: Introduce typed exception and convert Tournament_Service
Tournament_Service no longer references WP_Error.

- Review docs/wp-error-inventory-app-8.md and locate/choose the validation exception class (add one in Domain if absent, WordPress-free).
- Convert add_tournament, save_tournament, update_tournament, set_tournament_information and validate_tournament() to throw; remove the is_wp_error use near line 470.
- Update Tournament_Service unit tests.

### ✓ Step 2: Convert Season_Service and Admin::schedule_player_ratings
Season creation and rating scheduling throw typed exceptions.

- Replace WP_Error in Season_Service::create_season.
- Change Admin::schedule_player_ratings from bool|WP_Error to throwing on both failure producers.
- Update related unit tests.

### ✓ Step 3: Update consumers to catch exceptions
All is_wp_error callers handle exceptions at the adapter boundary with unchanged user-facing behaviour.

- Season_Action_Dispatcher, Tournament_Action_Dispatcher, Tournament_Information_Action_Dispatcher.
- Tournament_Admin_Controller (130, 323, 331): replace WP_Error $error parameter with a plain error array/message.
- Callers of schedule_player_ratings.
- Update dispatcher/controller tests.

### ✓ Step 4: Add services.no_wp_error guardrail and verify
New strict rule is live and the grep returns 0.

- Append the rule to Layer_Rules.php and snippet tests to Layer_Rules_Test.php.
- Run Architecture, Unit suites, phpstan, phpcs on touched files; confirm no baseline entries added.
- Update the N-2 row in the audit doc as delivered.