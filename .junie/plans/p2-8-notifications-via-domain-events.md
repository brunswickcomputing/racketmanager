---
sessionId: session-261215-134539-1ibe
---

# Requirements

### Overview & Goals
Audit P2-8 (APP-10): notifications are sent synchronously from legacy `Services/`. Send them through domain events handled by Application listeners and the existing async queue, so `Services/` stops calling `Notification_Service` / `Notify_Service` directly.

### Scope
**In:** the direct call sites for `send_next_fixture_notification`, `send_date_change_notification`, `send_chase_result_notification`, `send_chase_approval_notification`, `notify_team_withdrawal`, and `email_entry_form`.
**Out:** admin-triggered, interactive sends that need a result for the UI (`send_constitution`, `send_event_fixtures`, `contact_teams`, `contact_league_teams`). These stay synchronous behind an Application port.

### Functional Requirements
- Same emails, same recipients, same templates as now.
- Sends are queued and run asynchronously; if queueing fails, they fall back to synchronous execution (existing queue behaviour).
- Update the P2-8 row and the APP-10 status in the audit doc.
- No new baseline entries.

# Technical Design

### Current Implementation
- Event infrastructure exists: `Infrastructure/Events/Simple_Domain_Event_Dispatcher`, `Json_Domain_Event_Serializer`, `Wordpress_Async_Domain_Event_Queue` (Action Scheduler, then WP-Cron, then sync). `Domain/Events/Async_Domain_Event_Queue_Interface` is the port.
- Reference pattern: `Application/Fixture/Listeners/Fixture_Result_Recorded_Listener` with `Domain/Fixture/Events/*`.
- Direct senders:
  - `Services/Notification/Notification_Service` (865 lines)
  - `Services/Notify_Service`
  - `Services/Competition/Competition_Notification_Service`
- Direct call sites:
  - `Championship_Manager` (lines 245, 262)
  - `Competition/Knockout_Progression_Service` (143, 188, 312)
  - `Fixture_Service` (335)
  - `Fixture/Fixture_Maintenance_Service` (69, 132)
  - `League_Service` (1057)
  - `Competition_Entry_Service` (1071, 1930)
  - `Admin_Ajax_Adapter` (400)

### Key Decisions
- Events carry ids and scalars only (DOM-2). Listeners reload the entities.
- Events are serializable by `Json_Domain_Event_Serializer`.
- Listeners live in `Application/<Context>/Listeners/` and depend on a port `Application/<Context>/Ports/*_Notifier_Interface`.
- Concrete legacy services sit behind the ports in the Infrastructure adapters, until the notification logic itself moves out of `Services/`.
- The ports for interactive admin sends are synchronous and return a result object.

### Proposed Changes
1. New events in `Domain/Fixture/Events/`: `Fixture_Teams_Determined_Event` (next fixture), `Fixture_Date_Changed_Event`, `Fixture_Result_Chased_Event`, `Fixture_Result_Approval_Chased_Event`, `Team_Withdrawn_From_Fixture_Event`. In `Domain/Competition/Events/`: `Competition_Entry_Submitted_Event`.
2. Callers raise the events through the existing dispatch path (`Dispatches_Recorded_Events` / dispatcher) in place of calling the notification services.
3. New listeners in `Application/*/Listeners/` that call the notifier ports and are queued through `Async_Domain_Event_Queue_Interface`, as `Fixture_Result_Recorded_Listener` does.
4. Register listeners and bindings in the service providers and `Plugin_Bootstrap`.
5. Remove the `notification_service` / `notify_service` constructor dependencies from `Championship_Manager`, `Knockout_Progression_Service`, `Fixture_Service`, `Fixture_Maintenance_Service`, `League_Service` and `Competition_Entry_Service`.
6. Put the interactive admin sends (`Admin_Ajax_Adapter`, `League_Contact_Action_Dispatcher`) behind an Application port.

### Risks
- Async execution runs without a request context. Listeners must not use the current user or request data.
- Duplicate sends if both the old call and the event remain. Remove each old call in the same change that adds its event.
- Event payloads must round-trip through JSON serialization.

# Testing

### Validation Approach
- Unit tests for each listener: the right notifier method is called with the right ids.
- Serializer round-trip test for each new event.
- Update existing service tests to assert that the event is dispatched and that no notification call is made.

### Edge Cases
- Teams that are not numeric (bye or placeholder) raise no event.
- A fixture with no original date raises no date-change event.
- Queue failure falls back to a synchronous send.

### Checks
- `./vendor/bin/phpunit` (including the Architecture suite)
- `composer phpcs -- <touched files>`
- `composer phpstan`

# Delivery Steps

### ✓ Step 1: Fixture notification events and listeners
Next-fixture, date-change and chase notifications are sent via events and listeners.

- Add the events `Fixture_Teams_Determined_Event`, `Fixture_Date_Changed_Event`, `Fixture_Result_Chased_Event` and `Fixture_Result_Approval_Chased_Event` in `Domain/Fixture/Events/`.
- Add the listeners and notifier ports in `Application/Fixture/`.
- Add adapters that delegate to `Notification_Service`.
- Replace the calls in `Championship_Manager`, `Knockout_Progression_Service`, `Fixture_Service` and `Fixture_Maintenance_Service`.
- Register the bindings in the providers and `Plugin_Bootstrap`.
- Add unit and serializer tests.

### ✓ Step 2: Withdrawal and entry notifications via events
Team withdrawal and entry-form emails are sent via events.

- Add `Team_Withdrawn_From_Fixture_Event` and `Competition_Entry_Submitted_Event`.
- Add the listeners and ports.
- Replace the calls in `League_Service` and `Competition_Entry_Service`.
- Drop the unused `Notification_Service` and `Notify_Service` dependencies from those services.
- Add tests.

### ✓ Step 3: Port for interactive admin sends and audit update
Admin-triggered sends no longer depend on a concrete `Services\*` class, and the audit is updated.

- Add an Application port for constitution, captains, contact-teams and next-fixture sends.
- Type-hint it in `Admin_Ajax_Adapter` and `League_Contact_Action_Dispatcher`.
- Mark P2-8 and APP-10 status in `docs/ddd-architecture-audit-2026-12-09.md`.
- Run phpunit (all suites), phpcs and phpstan.