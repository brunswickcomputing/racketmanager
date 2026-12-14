---
sessionId: session-261213-010455-4jcu
---

# Requirements

### Goal
Audit item **P2-2** (closes APP-4, APP-6): Application and Services stop calling the WordPress runtime directly. Add translator, current-user, logger and transaction-manager ports. The `Scheduler_Interface`, option, settings and clock ports already exist and are reused. Route the remaining direct calls through them.

### In scope
- New ports in `Application/Ports/`: `Translator_Interface`, `Current_User_Interface`, `Logger_Interface`, `Transaction_Manager_Interface`.
- WordPress adapters in `Infrastructure/Wordpress/`, bound in a service provider.
- Migrate the audit's named call sites: `wp_schedule_single_event` in `Competition_Season_Handler` (lines 569, 583, 618 and 653) and in `Schedule_Fixture_Report_Listener`, via `Scheduler_Interface`.
- Migrate direct `get_option` in the four `Send_Tournament_*_Email_Handler` classes, via `Option_Gateway_Interface`.
- Migrate `get_permalink` and `get_the_ID` in `Get_League_Matches_Handler`.
- Migrate current-user, `error_log` and transaction call sites found in `Application/` (Club, League and Competition query handlers, `Auth_Service`).
- Wrap multi-aggregate writes such as `Competition_Season_Handler` in an explicit transaction.
- Add an architecture rule for these calls as a ratchet, with its baseline.

### Out of scope
- P2-3: replacing `WP_Error` and `false` returns.
- Dissolving the `Services/` classes themselves.
- Mass translation migration beyond what is feasible. Translation is covered by the ratchet baseline, which shrinks as call sites are migrated.

### Non-functional
Behaviour is unchanged. The `new` code adds no baseline entries to existing rules, and PHPCS and PHPStan stay clean.

# Technical Design

### Current state
- `Application/Ports/` already has `Scheduler_Interface` (`clear_event`, `schedule_single_event`), `Option_Gateway_Interface`, `Settings_Service_Interface` and `Security_Service_Interface`. `Domain/Ports/Clock_Interface` also exists.
- `Infrastructure/Wordpress/Wp_Scheduler` implements the scheduler.
- Transactions exist only in the `Repositories/Concerns/Wpdb_Transactions` trait, which the Fixture, Tournament, Team and Invoice repositories use.
- Direct runtime calls remain in `Application/Admin/Commands/Competition_Season_Handler.php`, `Fixture/Listeners/Schedule_Fixture_Report_Listener.php`, `Club/Queries/Get_Club_Handler.php`, `League/Queries/Get_League_Teams_Handler.php`, `Competition/Queries/Get_Competition_Handler.php`, `Login/Services/Auth_Service.php` and the `Send_Tournament_*_Email_Handler` classes.

### Key decisions
- Ports sit in `Application/Ports/`, with narrow typed signatures:
  - `Translator_Interface::translate(string $text): string`
  - `Current_User_Interface::id(): int`
  - `Current_User_Interface::can(string $capability): bool`
  - `Logger_Interface::error(string $message, array $context = []): void`
  - `Transaction_Manager_Interface::run(callable $work): mixed`
- `Transaction_Manager_Interface::run` commits on success, rolls back and rethrows on exception, and supports nesting through a depth counter.
- The adapters in `Infrastructure/Wordpress/` are `Wp_Translator`, `Wp_Current_User`, `Wp_Logger` and `Wpdb_Transaction_Manager`. `Wpdb_Transaction_Manager` takes `wpdb` by constructor injection. All are `final` and bound in an existing `*_Service_Provider` by `::class`.
- Handlers receive ports as required constructor parameters, with no `?X = null` fallbacks. Test doubles replace the global stubs.
- A new ratchet rule `application.no_wordpress_runtime` is added to `tests/Architecture/Rules/Layer_Rules.php`. It covers `wp_schedule_*`, `get_option`, `get_permalink`, `get_the_ID`, `wp_get_current_user`, `get_current_user_id`, `error_log`, and `__(` / `_e(` / `esc_html__(` if the translation calls are covered. A baseline is generated, and a positive/negative case is added to `Layer_Rules_Test.php`. Migrated files leave the baseline.

### Risks
- Translation text domain and extraction: the `Wp_Translator` adapter must keep `racketmanager.pot` extraction working. Mitigation: migrate translation incrementally, and only where a literal can stay in place.
- Nested transactions with the repositories' own transactions. Mitigation: depth counting in the manager.

# Testing

- Unit tests for each adapter and port consumer, using mocked ports: the scheduling handlers, the email handlers, `Transaction_Manager` commit, rollback and nesting.
- `./vendor/bin/phpunit --testsuite Architecture`, with the baseline only shrinking.
- Full `./vendor/bin/phpunit`, `composer phpcs -- <touched files>` and `composer phpstan`.

# Delivery Steps

### ✓ Step 1: Add runtime ports and WordPress adapters
Four new ports exist, with adapters bound in the container.

- Add `Translator_Interface`, `Current_User_Interface`, `Logger_Interface` and `Transaction_Manager_Interface` in `Application/Ports/`.
- Add `Wp_Translator`, `Wp_Current_User`, `Wp_Logger` and `Wpdb_Transaction_Manager` in `Infrastructure/Wordpress/`.
- Bind them in the service provider.
- Add unit tests for each adapter.

### ✓ Step 2: Route scheduler, option and URL calls through ports
Named direct calls in Application are gone.

- Use `Scheduler_Interface` in `Competition_Season_Handler` and `Schedule_Fixture_Report_Listener`.
- Use `Option_Gateway_Interface` in the four `Send_Tournament_*_Email_Handler` classes.
- Move the permalink and `get_the_ID` calls in `Get_League_Matches_Handler` behind a port or onto the request DTO.
- Update unit tests.

### ✓ Step 3: Adopt current-user, logger, transaction and translator ports
Remaining Application call sites use the new ports.

- Migrate current-user and `error_log` calls in the Club, League and Competition query handlers and in `Auth_Service`.
- Wrap the multi-aggregate writes in `Competition_Season_Handler` in `Transaction_Manager_Interface::run`.
- Migrate translation calls where feasible.
- Update tests.

### ✓ Step 4: Add architecture ratchet and update the audit
A guardrail prevents regressions.

- Add the `application.no_wordpress_runtime` ratchet rule with a baseline and a snippet test.
- Mark P2-2 as done in `docs/ddd-architecture-audit-2026-12-09.md`.
- Run the Architecture suite, the full PHPUnit run, PHPCS and PHPStan.