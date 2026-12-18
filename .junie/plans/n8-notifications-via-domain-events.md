---
sessionId: session-261218-101103-16cd
---

# Requirements

### Overview & Goals
Audit item N-8 / APP-10 (docs/ddd-architecture-audit-2026-12-16.md): replace the 5 direct notification calls in legacy Services with domain events handled by listeners, so Services no longer depend on notification services.

### Scope
In: 
- `Fixture_Result_Manager` lines 312 and 659 (`send_result_notification`)
- `Services/Result/Results_Checker_Manager` lines 99 and 154 (`send_result_error_notification`)
- `League_Service` line 1094 (`notify_withdrawn_team`)
- new strict rule `services.no_direct_notification_calls`
- removal of the `set_notification_service` / nullable setter injection used only for these calls
- audit doc update (APP-10 Resolved, N-8 done)

Out: N-6/N-7, other notification flows.

### Acceptance
- Direct calls: 5 -> 0.
- Emails are still sent with identical content, asynchronously via the existing scheduler where the existing listeners already do so.
- Architecture suite, PHPUnit, PHPCS and PHPStan stay green. No baseline entries are added.

# Technical Design

### Current Implementation
- Existing pattern: `Domain` events are recorded on entities (`Record_Events`), dispatched by `Repositories/Concerns/Dispatches_Recorded_Events` through `Application/Ports/Event_Dispatcher_Interface` (`Infrastructure/Wordpress/Wp_Event_Dispatcher`), and handled by listeners in `Application/<Context>/Listeners/` (e.g. `Fixture_Notification_Listener`, `Fixture_Result_Recorded_Listener`, `Competition_Entry_Notification_Listener`).
- The three call sites use optional (`?->`) setter-injected `Notification_Service` / `Competition_Notification_Service`.

### Key Decisions
- Reuse the existing event dispatcher and listener conventions. Events carry ids and scalars only (DOM-2): fixture id, status, message, actioned_by id; checker id, match id, penalty; league id, team id, season.
- Services dispatch via the injected `Event_Dispatcher_Interface` (required, not nullable) rather than calling notification services. Check first whether `Fixture_Result_Recorded_Listener` already covers the result notification, to avoid duplicate emails.
- Listeners load entities from repository ports and call the notification service through an Application port.

### Proposed Changes
1. Add events in `Domain/Fixture/Events` (`Fixture_Result_Notification_Requested`, `Result_Error_Detected`) and `Domain/League/Events` (`League_Team_Withdrawn`), named per existing event files.
2. Add listeners in `Application/Fixture/Listeners` and `Application/League/Listeners`, registered in the matching service provider and listener registry.
3. Replace the 5 calls with `$this->events->dispatch(...)`; drop the notification-service setters and wiring in the providers.
4. Add the rule to `tests/Architecture/Rules/Layer_Rules.php` (strict, scope `Services/`, flags method calls named `send_result_notification`, `send_result_error_notification`, `notify_withdrawn_team`), plus a positive/negative snippet in `Layer_Rules_Test`.

### Risks
- Duplicate or missing emails: verify the mapping of the `$confirmed ?: 'P'` status and the `actioned_by` false/id conversion.
- Listener ordering and transaction timing: dispatch after the state is persisted.
- Previously silent null-safe calls now always run; guard in listeners.

# Testing

### Validation Approach
- Unit tests per listener: the right notification method is called with mapped arguments.
- Unit tests for the three services: they dispatch the expected event and no longer reference notification services.
- `./vendor/bin/phpunit --testsuite Architecture` and the full suite; `composer phpcs -- <files>`; `composer phpstan`.
- Edge cases: `actioned_by` absent, a null status message, a withdrawal for an unknown league.

# Delivery Steps

### ✓ Step 1: Fixture result notification via domain event
Fixture_Result_Manager no longer calls send_result_notification (2 calls -> 0).

- Add the event in Domain/Fixture/Events with id/scalar payload.
- Add a listener in Application/Fixture/Listeners that calls Notification_Service through a port. Check for overlap with Fixture_Result_Recorded_Listener.
- Dispatch via Event_Dispatcher_Interface from the two sites; remove the nullable notification dependency.
- Register the listener; add unit tests.

### ✓ Step 2: Result checker error notification via domain event
Results_Checker_Manager no longer calls send_result_error_notification (2 calls -> 0).

- Add a Result_Error_Detected event and listener.
- Replace the calls at lines 99 and 154 with dispatch.
- Remove set_notification_service and its provider wiring.
- Add unit tests.

### ✓ Step 3: Withdrawn team notification via domain event
League_Service no longer calls notify_withdrawn_team (1 call -> 0).

- Add a League_Team_Withdrawn event in Domain/League/Events.
- Add a listener in Application/League/Listeners that calls Competition_Notification_Service through a port.
- Replace the call at line 1094 and remove the nullable service injection.
- Add unit tests.

### ✓ Step 4: Add strict architecture rule and update audit
The guardrail enforces zero direct notification calls in Services.

- Append `services.no_direct_notification_calls` (strict) to Layer_Rules.php and add positive/negative cases to Layer_Rules_Test.
- Run the Architecture suite, full PHPUnit, PHPCS and PHPStan.
- Mark APP-10 and N-8 done in docs/ddd-architecture-audit-2026-12-16.md and update the rule counts in the guidelines docs.