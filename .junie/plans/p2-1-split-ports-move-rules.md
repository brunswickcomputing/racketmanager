---
sessionId: session-261212-012502-100h
---

# Requirements

### Overview
Audit P2-1 (closes APP-1, APP-2, APP-7): split the method-for-method mirror ports per use case and move business rules from Services/Application into Domain.

### Scope
In: the APP-7 rules; splitting `Competition_Service_Interface` (46 methods), `Tournament_Service_Interface` (42), `Competition_Config_Validator_Interface` (44), `Player_Service_Interface` (25), `Event_Query_Service_Interface` (23) into narrow ports.
Out: P2-2 (translator, current-user, scheduler, transaction ports) and P2-3 (WP_Error replacement). Concrete god services may stay in `Services/` behind the new ports; full dissolution continues incrementally.

### Acceptance
No behaviour change. Full PHPUnit, Architecture suite and PHPCS/PHPStan are green. No new baseline entries. The audit table is updated.

# Technical Design

### Current Implementation
APP-7 rules live at: `Services/Competition_Service::calculate_team_ratings`, `Services/Championship_Factory::calculate_num_seeds` and `determine_current_final` (private), `Services/Fixture/Fixture_Permission_Service::determine_player_cap_update_mode` (private), `Application/Competition/Queries/Get_Competition_Entry_Handler::calculate_player_age` (private), `Services/Standings/Standings_Service::calculate_points`, `Services/Fixture/Fixture_Result_Manager::apply_penalty`. Ports are in `Application/<Context>/Ports/` and mirror the services.

### Key Decisions
- Pure rules become Domain value objects or domain services, with no WordPress, `stdClass` or outer-layer imports. Examples: `Domain/Competition/Seeding_Policy` (num seeds, current final), `Domain/Competition/Player_Age` (age at a date), `Domain/Fixture/Player_Cap_Update_Policy`, `Domain/Fixture/Penalty` and `Domain/League/Points_Calculator`. `Fixture::apply_penalty` becomes an entity method guarding its invariant.
- `calculate_team_ratings` is orchestration plus a rating rule: extract the rating calculation to a Domain service and leave orchestration in a handler.
- Port splitting is by consumer use case (e.g. `Competition_Reader_Interface`, `Competition_Season_Manager_Interface`, `Competition_Rating_Interface`). The concrete service implements several narrow interfaces, each bound in the `*_Service_Provider`. Consumers (handlers, Admin, Presentation) type-hint only the narrow port they use. The old fat interface is removed once it has no consumers.
- Do this incrementally, one port at a time, to keep each change reviewable.

### Risks
Wide consumer fan-out (Admin controllers import these 10-26 times). Mitigate by changing one port per step and running the Architecture suite each time. Tests mocking the fat interfaces need updating. Preserve behaviour with characterization tests before moving each rule.

# Testing

- Add Unit tests in `tests/Unit/Domain/` for each extracted rule, written first from existing behaviour.
- Run `./vendor/bin/phpunit` (all suites) and `--testsuite Architecture`; confirm the baseline is not changed.
- Run `composer phpcs -- <touched files>` and `composer phpstan`.
- Check that the container boots with the new bindings.

# Delivery Steps

### ✓ Step 1: Extract APP-7 rules into Domain
All seven listed business rules live in Domain with unit tests, and the old call sites delegate to them.

- Add characterization tests for current behaviour of `calculate_num_seeds`, `determine_current_final`, `determine_player_cap_update_mode`, `calculate_player_age`, `calculate_points`, `apply_penalty` and the rating calculation.
- Create Domain value objects, services or entity methods (e.g. `Seeding_Policy`, `Player_Age`, `Player_Cap_Update_Policy`, `Fixture::apply_penalty`, `Points_Calculator`, rating service).
- Make `Championship_Factory`, `Fixture_Permission_Service`, `Get_Competition_Entry_Handler`, `Standings_Service`, `Fixture_Result_Manager` and `Competition_Service` delegate to them.
- Keep the Domain free of WordPress, `stdClass` and outer-layer imports, and run the Architecture suite.

### ✓ Step 2: Split Competition and Tournament ports per use case
`Competition_Service_Interface` and `Tournament_Service_Interface` are replaced by narrow per-use-case ports bound in the providers.

- Map each method to its consumers (handlers, Admin controllers, Presentation).
- Define narrow interfaces in `Application/Competition/Ports/` and `Application/Tournament/Ports/`.
- Have the services implement them, bind them in the `*_Service_Provider`, and re-type consumers and tests.
- Delete the fat interfaces once unused.

### ✓ Step 3: Split config validator, player and event query ports
`Competition_Config_Validator_Interface`, `Player_Service_Interface` and `Event_Query_Service_Interface` are split the same way.

- Define narrow ports and bind them in the providers.
- Re-type consumers and update mocks in `tests/Unit`.
- Remove the old interfaces.
- Run the full PHPUnit suites, PHPCS on touched files and PHPStan.

### ✓ Step 4: Update audit document
The audit marks P2-1 progress.

- Mark P2-1 done in `docs/ddd-architecture-audit-2026-12-09.md` and note the status of APP-1, APP-2 and APP-7.
- Record any remaining fat ports as follow-ups.
- Confirm that regenerating baselines produces no diff.