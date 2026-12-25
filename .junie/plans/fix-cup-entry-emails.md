---
sessionId: session-261224-225027-1rp9
---

# Requirements

### Overview & Goals
A successful cup entry should email the club match secretary (CC the cup secretary) with the entry confirmation. Currently the entry succeeds but no email arrives.

### Scope
- In: cup entry email chain (`Competition_Entry_Service::cup_entry_valid` / `send_entry_form`, `Competition_Entry_Notification_Listener`, `Wordpress_Async_Domain_Event_Queue`, `Wp_Mailer`).
- Out: league and tournament entry emails (unless they share the same defect).

### Functional Requirements
- After a valid cup entry, one email is sent to the match secretary with the cup secretary in From/CC.
- Failures to send are logged and never silently lost.

# Technical Design

### Current Implementation
Flow: `Frontend_Ajax_Adapter::cup_entry` -> `Submit_Cup_Entry_Handler` -> `Competition_Entry_Service::request_cup_entry` -> `cup_entry_valid` (builds headers, `option_service->get_confirmation_email('cup')`) -> `send_entry_form` (`player_service->get_match_secretary_details`, renders `templates/email/cup-entry.php`) -> dispatch `Competition_Entry_Submitted_Event` -> `Competition_Entry_Notification_Listener::__invoke` enqueues on `Wordpress_Async_Domain_Event_Queue` (Action Scheduler, then WP-Cron, then sync) -> `process_async_event` (hook bound in `Plugin_Bootstrap`) -> `handle()` -> `Wp_Mailer::send` -> `wp_mail`.
The wiring (`Competition_Service_Provider`, serializer allow-list, template) all appears correct, and the cup path mirrors the league path.

### Suspected causes (to confirm)
1. `Wp_Mailer::send` discards the `wp_mail` result and `wp_mail_failed` errors, so failures are invisible. `Wp_Mailer` also returns false silently on an empty recipient.
2. `get_confirmation_email('cup')` is empty/unset, giving `From: Cup Secretary <>` headers, or the match secretary has no email, giving `' <> '`.
3. The queued job is never run because Action Scheduler or WP-Cron is not firing locally.
4. `get_match_secretary_details` returns incomplete data.

### Proposed Changes
- Diagnose: add temporary/permanent logging in `Wp_Mailer::send` (log when recipient/subject empty, when `wp_mail` returns false, and hook `wp_mail_failed`), and in `Competition_Entry_Notification_Listener::handle`.
- In `cup_entry_valid`/`send_entry_form`: guard against an empty `$email_from` and an empty match secretary email; log and skip header/recipient construction rather than building invalid addresses (fall back to the cup secretary address as recipient).
- Fix the confirmed cause (option/config, recipient fallback, or queue execution) and keep the change inside existing layers; no new baseline entries.

### Risks
If the cause is purely environmental (local mail transport or cron), the code change is limited to error visibility and recipient guards.

### Follow-up: `profile` NULL insert error
`cup_entry_valid` (around line 1282) builds a `stdClass` for a new league team without `profile`; `League_Team::get_profile()` returns null and the NOT NULL `profile` column rejects the insert (`League_Team_Repository::save`). Fix: set `$league_team->profile = Team_Profile::ACTIVE->value;` before `League_Team_Factory::from_object` (as the path near line 1998 already does); optionally log a false `save` result.
The `ActionScheduler_Action::$args too long` message is the documented fallback (event docblock: AS rejected, then WP-Cron, then sync send), so the queue is left unchanged.

# Testing

### Validation Approach
- Follow-up test: cup entry with no existing league teams saves a `League_Team` whose `get_profile()` is 1.
- Unit test `Wp_Mailer` / listener failure logging; unit test `send_entry_form` with missing secretary email and empty confirmation email.
- Run `./vendor/bin/phpunit --filter Competition_Entry` and `--testsuite Architecture`; run `composer phpcs -- <files>`.
- Manual: submit a cup entry and check the log and mail catcher.

# Delivery Steps

### ✓ Step 1: Add mail failure visibility and confirm root cause
Mail send failures are logged so the real cause of the missing cup email can be identified.

- Update `Wp_Mailer::send` to log empty recipient/subject and a false `wp_mail` result, and capture `wp_mail_failed` details.
- Add logging in `Competition_Entry_Notification_Listener::handle`.
- Reproduce a cup entry and read the log to confirm which suspected cause applies.

### ✓ Step 2: Harden cup entry email construction and fix the cause
A valid cup entry reliably produces an email with valid From/CC/To addresses.

- In `Competition_Entry_Service::cup_entry_valid` and `send_entry_form`, guard against empty confirmation email and missing match secretary email, with a logged fallback recipient.
- Apply the fix for the confirmed cause (config, recipient, or queue execution path).
- Add unit tests in `tests/Unit` covering the guards and mailer logging; run PHPUnit (Unit + Architecture) and phpcs on touched files.

### ✓ Step 3: Set active profile for new cup league teams
New cup league team rows are saved with profile ACTIVE and no DB error.

- Edit the new-team branch of `Competition_Entry_Service::cup_entry_valid` to set `profile` to `Team_Profile::ACTIVE->value`.
- Log when `League_Team_Repository::save` returns false.

### ✓ Step 4: Add regression test and validate
A unit test proves the saved league team has a non-null profile.

- Add the test in `tests/Unit/Services/Competition_Entry_Service_Test.php`, capturing the saved `League_Team`.
- Run focused, Unit and Architecture suites, plus PHPCS and PHPStan on touched files.