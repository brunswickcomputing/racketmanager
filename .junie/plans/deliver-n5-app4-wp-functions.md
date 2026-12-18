---
sessionId: session-261217-162537-celh
---

# Requirements

### Goal
Deliver roadmap item **N-5** (APP-4) from `docs/ddd-architecture-audit-2026-12-16.md`. Remove the 27 non-translation WordPress function calls outside `Auth_Service` from `src/php/Application/`.

### Scope
- 10 `do_action`/`apply_filters` calls. They are in the listeners `Fixture_Scheduled_Listener`, `Fixture_Result_Recorded_Listener`, `Tournament_Partner_Removed_Listener`, `Tournament_Entry_Withdrawn_Listener`, `Tournament_Entry_Accepted_Listener`, `Tournament_Entry_Audit_Listener` and `Invoice_Issued_Listener`. They are also in `Common/League_Mode_Lookup`, `Sport_Lookup` and `Point_Format_Lookup`.
- 8 `esc_html`/`esc_url` calls in the four `Send_Tournament_*_Email_Handler` classes: Partner_Removed, Pending_Entry, Unpaid_Entry and Payment_Receipt.
- 7 calls in `Login/Queries/Get_Login_Form_Handler`: `esc_url_raw` x3, `esc_url`, `home_url`, `wp_specialchars_decode`, `wp_validate_redirect`.
- 2 calls in `General/Queries/Get_Invoice_Handler`: `wp_login_url`, `wp_specialchars_decode`.
- Reuse the N-3 URL/redirect port (`Redirect_Gateway_Interface`), including the login URL.

### Out of scope
- `Auth_Service` (N-3 owns it).
- Translation calls (N-4 and N-6).
- `get_option` calls. Those may already be counted under the option port; check them against the baseline.

### Acceptance
- Non-translation occurrences outside `Auth_Service` go from 27 to 0.
- The `application.no_wordpress_functions` baseline shrinks, and no baseline entries are added.
- Behaviour is unchanged: the same hooks fire with the same arguments, and email and login output is identical.

# Technical Design

### Key decisions
- **Hooks**: add `Application/Ports/Event_Dispatcher_Interface` (`dispatch_action(string $hook, mixed ...$args): void`) and `Application/Ports/Filter_Gateway_Interface` (`apply(string $hook, mixed $value, mixed ...$args): mixed`). Adapters sit in `Infrastructure/Wordpress/` and wrap `do_action` and `apply_filters`. They are bound in the service provider. Do not put the interfaces in `Infrastructure/`; `Ports_Location_Test` guards port locations.
- **Escaping**: Application handlers return raw values. Escaping moves to the email template or presenter (`Presentation/` or the mail template layer). Handlers pass plain URL and name strings.
- **Login and invoice URLs**: extend `Redirect_Gateway_Interface` (from N-3), or add a narrow port. It needs `login_url()`, `home_url()`, `validate_redirect($url, $fallback)` and `sanitize_url($url)`. The WP adapter implements them. `wp_specialchars_decode` moves into the adapter or presenter, which is the boundary where the value is read.
- Follow the guidelines: constructor injection, `X::class` bindings, no fallback construction, strict types.

### Files
New ports and adapters go in `Application/Ports/` and `Infrastructure/Wordpress/`. The affected handlers are listed under Scope. Also touch the provider and its bindings, the email templates or presenters, `tests/Architecture/baseline.json`, and the unit tests for each handler.

### Risks
- Hook-name or argument drift. Mitigate with unit tests that assert the dispatcher receives the same arguments.
- Double escaping in emails. Check the rendered output.
- Changes to the login redirect logic. Cover them with tests.
- Lookups that call `apply_filters` may run at boot. Keep the port resolvable in the container.

# Testing

- Run `./vendor/bin/phpunit --testsuite Unit`, then `--testsuite Architecture`.
- Regenerate the baseline with `RM_ARCH_UPDATE_BASELINE=1`, run it twice, and confirm there is no second diff.
- Run `composer phpcs -- <touched files>` and `composer phpstan`.
- Add unit tests for the new adapters and for the handlers (mock ports).
- Verify there are no non-translation WP functions left in `Application/` outside `Auth_Service`.

# Delivery Steps

### ✓ Step 1: Add event/filter ports and migrate hook calls
The 10 do_action/apply_filters calls in Application go through new ports.

- Create `Event_Dispatcher_Interface` and `Filter_Gateway_Interface` in `Application/Ports/`.
- Add WordPress adapters in `Infrastructure/Wordpress/` and bind them in the provider.
- Inject the ports into the 7 listeners and into `League_Mode_Lookup`, `Sport_Lookup` and `Point_Format_Lookup`.
- Add unit tests that assert hook names and arguments.

### ✓ Step 2: Move escaping out of tournament email handlers
The 8 esc_html/esc_url calls in the Send_Tournament_* handlers are gone.

- Make the four handlers pass raw values.
- Escape in the email templates or presenter.
- Add tests that check the rendered output is unchanged.

### ✓ Step 3: Port login/invoice URL handling
Get_Login_Form_Handler (7 calls) and Get_Invoice_Handler (2 calls) have no direct WP calls.

- Extend `Redirect_Gateway_Interface` or add a narrow port with login_url, home_url, validate_redirect and sanitize_url. Update the adapter.
- Do the decoding in the adapter or presenter.
- Update the handlers and their tests.

### ✓ Step 4: Shrink baseline and verify guardrails
The baseline shrinks and all checks pass.

- Regenerate `tests/Architecture/baseline.json` and confirm a second run gives no diff.
- Run the Unit and Architecture suites, phpcs on touched files, and phpstan.
- Mark N-5 as delivered in the audit doc, with updated counts (27 to 0).