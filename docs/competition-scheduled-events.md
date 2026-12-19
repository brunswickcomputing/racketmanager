### Competition Scheduled Events & Automation Architecture

This document details the automated WordPress cron events scheduled by RacketManager for competitions. The automation architecture is designed to maximize operational efficiency, minimize administrative friction, eliminate human error, and guarantee fair and timely competition operations across leagues, tournaments, and cups.

---

### 1. Overview & Architectural Design

Managing tennis and racket sports competitions involves multi-stakeholder coordination—spanning league secretaries, tournament directors, club administrators, team captains, and players. Manual execution of recurring deadlines, notifications, ratings, and result reconciliations introduces significant systemic risk, administrative bottlenecks, and delays.

To achieve optimal outcomes for all participants:
- **Asynchronous Execution:** Heavy computation (e.g., seeding calculations) and outbound communications (e.g., email broadcasts, invoices) are offloaded to scheduled background events, preserving HTTP request responsiveness.
- **Idempotency & Clean State:** Before any single milestone event is scheduled, existing scheduled hooks with matching parameters are systematically cleared via `Wp_Scheduler::clear_scheduled_event()` to prevent duplicate notifications or redundant operations.
- **Container-Driven Dispatch:** Cron hooks are routed either directly to the main application orchestrator or resolved through PSR-4 container service interfaces in `Plugin_Bootstrap` (`Plugin_Bootstrap::SERVICE_TASK_HOOKS` and `Plugin_Bootstrap::APP_TASK_HOOKS`), ensuring strict layer isolation and testability.

---

### 2. League & Team Competition Season Lifecycle Events

During the lifecycle of a league or team competition, the administrative handler `Competition_Season_Handler` orchestrates four key automated milestones when season settings are updated.

#### `rm_notify_team_entry_open`
- **Trigger:** Configured when a competition season has an entry opening date (`$season->date_open`) on or after the current date.
- **Schedule Timing:** Scheduled as a single event at `00:00:01` on the season opening date (`$season->date_open`).
- **Arguments:** `[ $competition_id, (int) $season->name ]`
- **Handler:** `Competition_Entry_Service_Interface::notify_team_entry_open`
- **Operational Utility:** Notifies club contacts and team administrators the moment registration opens. This maximizes entry lead time, accelerates team enrollment, and allows clubs ample time to organize rosters.

#### `rm_notify_team_entry_reminder`
- **Trigger:** Configured when a competition season has an entry closing date (`$season->date_closing`) on or after the current date.
- **Schedule Timing:** Scheduled as a single event at `00:00:01` exactly 7 days prior to the entry closing date (`Date_Util::amend_date($season->date_closing, 7, '-')`).
- **Arguments:** `[ $competition_id, (int) $season->name ]`
- **Handler:** `Competition_Entry_Service_Interface::notify_team_entry_reminder`
- **Operational Utility:** Prompts clubs that have not completed their team entries before registration closes. Chasing delinquent entries automatically prevents deadline lapses, reduces last-minute administrative panic, and avoids late fixture re-draws.

#### `rm_calculate_team_ratings`
- **Trigger:** Scheduled when a competition is configured for team entry (`$competition->is_team_entry`).
- **Schedule Timing:** Scheduled as a single event at `23:59:00` on the season closing date (`$season->date_closing`). If no closing date is defined, it runs in the current UTC hour (`mktime($hour, 0, 0, $month, $day, $year)`).
- **Arguments:** `[ $competition_id, (int) $season->name ]`
- **Handler:** `Competition_Rating_Interface::calculate_team_ratings`
- **Operational Utility:** Computes aggregate team ratings across registered player rosters at the close of entries. Performing objective, algorithmic rating calculations guarantees competitive balance and fair division placement across the league.

#### `rm_send_invoices`
- **Trigger:** Scheduled when a season charge is created or updated with a future billing date (`$charge->date`).
- **Schedule Timing:** Scheduled as a single event at `00:00:01` on the specified charge date (`$charge->date`).
- **Arguments:** `[ $charge_id ]`
- **Handler:** `Invoice_Command_Service_Interface::send_invoices_for_charge`
- **Operational Utility:** Consolidates competition and per-event team entry charges across clubs and dispatches itemized invoices with billing metadata. Automating billing minimizes payment lag, protects organizational cash flow, and eliminates tedious manual accounting reconciliation.

---

### 3. Tournament Competition Lifecycle Events

Tournaments operate on compact, high-stakes timelines with strict registration windows and draw dependencies. `Tournament_Service` configures four automated events tailored to tournament milestones.

#### `rm_notify_tournament_entry_open`
- **Trigger:** Configured when a tournament is created or updated with an entry open date (`$tournament->get_open_date()`).
- **Schedule Timing:** Scheduled as a single event at `00:00:01` on the tournament opening date.
- **Arguments:** `[ $tournament_id ]`
- **Handler:** `Competition_Entry_Service_Interface::notify_tournament_entry_open`
- **Operational Utility:** Broadcasts registration invitations to prospective competitors on opening day, maximizing tournament awareness, entry velocity, and bracket fill rates.

#### `rm_notify_tournament_entry_reminder`
- **Trigger:** Configured when a tournament has an entry closing date (`$tournament->get_closing_date()`).
- **Schedule Timing:** Scheduled as a single event at `00:00:01` exactly 7 days before the entry closing date (`Date_Util::amend_date($tournament->get_closing_date(), 7, '-')`).
- **Arguments:** `[ $tournament_id ]`
- **Handler:** `Competition_Entry_Service_Interface::notify_tournament_entry_open_reminder`
- **Operational Utility:** Alerts players approaching the cutoff, minimizing unfulfilled entry quotas and avoiding truncated or uneven tournament draw brackets.

#### `rm_calculate_tournament_ratings`
- **Trigger:** Configured when tournament entries close.
- **Schedule Timing:** Scheduled as a single event at `00:00:01` exactly 1 day after tournament closing date (`Date_Util::amend_date($tournament->get_closing_date(), 1)`).
- **Arguments:** `[ $tournament_id ]`
- **Handler:** `Tournament_Scheduled_Tasks_Interface::calculate_player_team_rating_for_tournament`
- **Operational Utility:** Ingests latest player ratings and computes seedings across singles and doubles events once the entrant roster is finalized, ensuring objective bracket generation and preventing seeding disputes.

#### `rm_notify_tournament_finalists`
- **Trigger:** Configured when a tournament defines an end/finals date (`$tournament->get_end_date()`).
- **Schedule Timing:** Scheduled as a single event at `00:00:01` exactly 5 days before the tournament end date (`Date_Util::amend_date($tournament->get_end_date(), 5, '-')`).
- **Arguments:** `[ $tournament_id ]`
- **Handler:** `Tournament_Scheduled_Tasks_Interface::notify_finalists_for_tournament`
- **Operational Utility:** Sends schedule details, court allocations, and match briefings to finalists and officials. Providing timely operational clarity maximizes attendance and spectator coordination for tournament finals.

---

### 4. Daily Fixture Operations & Result Resolution

Active league and cup competitions require continuous match result reporting and mutual opponent confirmation. Rather than relying on manual intervention, `Wp_Scheduler::schedule_confirmation_events()` configures daily recurring events when competition options are saved via `Options_Action_Dispatcher`.

#### `rm_resultPending`
- **Schedule Frequency:** Recurring daily at `19:00` local time.
- **Arguments:** `[ $competition_type ]` (e.g., `'league'`, `'cup'`)
- **Handler:** `RacketManager::chase_pending_results` delegating to `Pending_Result_Orchestrator_Interface::chase_pending_results`
- **Operational Utility:** Scans for completed fixtures where scores have not been entered within the configured entry window (`resultPending`). Dispatches automated email reminders to designated team captains, ensuring league tables stay continuously accurate without league secretary intervention.

#### `rm_confirmationPending`
- **Schedule Frequency:** Recurring daily at `19:00` local time.
- **Arguments:** `[ $competition_type ]` (e.g., `'league'`, `'cup'`)
- **Handler:** `RacketManager::chase_pending_approvals` delegating to `Pending_Result_Orchestrator_Interface::chase_pending_approvals`
- **Operational Utility:** Identifies entered results awaiting opponent approval (`confirmationPending`). Sends reminder alerts to the non-submitting captain and executes automatic result confirmation when the configured timeout period (`confirmationTimeout`) expires, preventing unconfirmed score deadlocks.

---

### 5. External Integration & Asynchronous Result Reporting

#### `racketmanager_report_fixture_result`
- **Trigger:** Dispatched via domain event listener `Schedule_Fixture_Report_Listener` upon completion of `Fixture_Result_Finalized_Event`.
- **Schedule Timing:** Scheduled immediately (`time()`) as a single background event.
- **Arguments:** `[ $fixture_id, $competition_type ]`
- **Handler:** `RacketManager::report_fixture_result` delegating to `Result_Reporting_Service_Interface::report_result`
- **Operational Utility:** Transmits verified fixture scores to external bodies (e.g., the Lawn Tennis Association / LTA or World Tennis Number registries). Executing API transmissions asynchronously insulates the user interface from network latency and guarantees match result submission without HTTP request timeouts.

---

### 6. Event Registry & Reference Matrix

| Hook Identifier | Schedule Timing / Recurrence | Arguments | Invocation Source | Service Handler Interface | Core Beneficiary & Purpose |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `rm_notify_team_entry_open` | Single: `00:00:01` on open date | `[ $comp_id, $season ]` | `Competition_Season_Handler` | `Competition_Entry_Service_Interface` | Clubs: Timely notification of registration opening |
| `rm_notify_team_entry_reminder` | Single: `00:00:01` 7 days prior to close | `[ $comp_id, $season ]` | `Competition_Season_Handler` | `Competition_Entry_Service_Interface` | Clubs: Deadline reminder to prevent missed entries |
| `rm_calculate_team_ratings` | Single: `23:59:00` on close date | `[ $comp_id, $season ]` | `Competition_Season_Handler` | `Competition_Rating_Interface` | Competition: Objective ratings calculation for division seeding |
| `rm_send_invoices` | Single: `00:00:01` on charge date | `[ $charge_id ]` | `Competition_Season_Handler` | `Invoice_Command_Service_Interface` | Treasury: Automated invoice dispatch and prompt revenue collection |
| `rm_notify_tournament_entry_open` | Single: `00:00:01` on open date | `[ $tournament_id ]` | `Tournament_Service` | `Competition_Entry_Service_Interface` | Players: Registration open notification |
| `rm_notify_tournament_entry_reminder` | Single: `00:00:01` 7 days prior to close | `[ $tournament_id ]` | `Tournament_Service` | `Competition_Entry_Service_Interface` | Players: Closing reminder to avoid under-subscribed draws |
| `rm_calculate_tournament_ratings` | Single: `00:00:01` 1 day after close | `[ $tournament_id ]` | `Tournament_Service` | `Tournament_Scheduled_Tasks_Interface` | Tournament: Accurate seedings based on final entrant list |
| `rm_notify_tournament_finalists` | Single: `00:00:01` 5 days before finals | `[ $tournament_id ]` | `Tournament_Service` | `Tournament_Scheduled_Tasks_Interface` | Finalists: Match schedule and event logistics advance notice |
| `rm_resultPending` | Daily recurring at `19:00` | `[ $competition_type ]` | `Options_Action_Dispatcher` via `Wp_Scheduler` | `Pending_Result_Orchestrator_Interface` | League: Daily chasing of missing match scores |
| `rm_confirmationPending` | Daily recurring at `19:00` | `[ $competition_type ]` | `Options_Action_Dispatcher` via `Wp_Scheduler` | `Pending_Result_Orchestrator_Interface` | League: Chasing score verification and auto-confirming on timeout |
| `racketmanager_report_fixture_result` | Immediate single event on finalization | `[ $fixture_id, $competition_type ]` | `Schedule_Fixture_Report_Listener` | `Result_Reporting_Service_Interface` | External Bodies: Asynchronous match result reporting (e.g. LTA) |

---

### 7. Diagnostics & Testing

To verify or debug scheduled competition events during development or automated testing:
- **Inspect Next Run:** Use `wp_next_scheduled( $hook, $args )` to query pending timestamps.
- **WP-CLI Inspection:** Run `wp cron event list --fields=hook,next_run,args` to view active competition tasks in local environments.
- **Clear Events:** Utilize `Wp_Scheduler::clear_scheduled_event( $hook, $args )` to safely remove orphaned tasks without side effects.
