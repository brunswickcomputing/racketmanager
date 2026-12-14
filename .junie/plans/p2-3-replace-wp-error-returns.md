---
sessionId: session-261214-094345-kl33
---

# Requirements

### Overview & Goals
Audit roadmap P2-3 (finding APP-8): replace `WP_Error` / `false` / `null` failure returns in `Application/` with typed exceptions or result objects, so handlers have one error contract. Guideline: new handlers must not return `WP_Error` or `false` for failure.

### Scope
- In: the ~19 `Application/` files that reference `WP_Error` (about 67 occurrences): Club_Input_Validator, Team_Service_Interface, Submit_Tournament_Entry/Partner_Handler, Tournament_Setup/Plan_Interface, Competition_Season_Handler, Submit_Club_Entry_Authorizer, Submit_League/Cup_Entry_Handler, Competition_Config_Interface, Competition_Entry_Service_Interface, Finance_Service_Interface, Auth_Service, Create/Update_Player_Handler, Player_Registration/Registration_Service/Player_Rating_Scheduler interfaces. Matching legacy `Services/*` implementations (Team, Tournament, Competition, Player, Season, Registration, Competition_Entry, Finance, validators) and the driving adapters (Admin controllers, Ajax adapters, REST) that consume the results.
- Out: the legacy `Services/` `return false` sites that are not behind an Application port, the catch-all `Throwable` cleanup, and the `error_log` removal. These stay as follow-up debt.

### Functional Requirements
- Behaviour visible to users (messages, field errors, redirects) is unchanged.
- Validation failures carry field-keyed messages.
- Add the ratchet rule `application.no_wordpress_classes` (audit Appendix B) with a baseline that shrinks to zero for `WP_Error`.

# Technical Design

### Current Implementation
Application ports and handlers expose `WP_Error|X` return types. Legacy `Services/*` build the `WP_Error`, and the adapters call `is_wp_error()`. See `Application/Player/Commands/Create_Player_Handler.php` and `Services/Player_Service.php`.

### Key Decisions
- Validation failures throw a new `Domain\Shared\Validation_Failed_Exception` (or reuse an existing one if present). It carries `array<string,string> $errors` and the message. It is pure PHP, so the Domain stays clean.
- Business or permission failures throw typed exceptions (`Not_Permitted_Exception` and similar, reusing existing exceptions where present).
- Operations with several expected outcomes return a readonly result object instead of an exception.
- Adapters (Admin controllers, Ajax adapters) catch the exceptions and translate them to the existing messages/responses. Nonce and capability checks stay in the adapters.
- Do it port by port. Change the interface and the legacy implementation together, and update the callers in the same step so the suite stays green.

### Proposed Changes
1. Inventory every `WP_Error` return in `Application/` and its implementers in `Services/`, and every `is_wp_error` consumer.
2. Introduce the exception and result types in `Domain/Shared/`.
3. Convert each port in groups: Player, Club/Team, Competition/Tournament, Finance/Auth.
4. Update handlers, the `Services/` implementations, adapters and tests.
5. Add the `application.no_wordpress_classes` rule to `tests/Architecture/Rules/Layer_Rules.php`, with a positive/negative snippet in `Layer_Rules_Test.php`. Generate the baseline with `RM_ARCH_UPDATE_BASELINE=1`, containing only the non-`WP_Error` classes if any remain.
6. Update the audit doc (P2-3 done, APP-8 status).

### Risks
- Callers that are not found by grep, such as templates, JS or REST consumers of `is_wp_error`. Mitigation: search `is_wp_error` across `src/php` and `templates`.
- Behaviour drift in error messages. Mitigation: keep the message text and the field keys identical, and assert them in tests.
- Unit tests use `WP_Error` stubs in `tests/wp-stubs.php`. Keep those stubs, since they are WordPress stubs.

# Testing

- Update the unit tests of each converted handler to assert thrown exceptions, including field errors.
- Add tests for the new exception and result types.
- Run `./vendor/bin/phpunit` (all suites, including `Architecture`), `composer phpcs -- <touched files>` and `composer phpstan`, adding no baseline entries.
- Edge case: grep confirms that no `is_wp_error` consumer is left for a converted port.

# Delivery Steps

### ✓ Step 1: Inventory and add error types
Shared exception/result types exist and the full WP_Error call-chain list is known.

- Grep `WP_Error` and `is_wp_error` across `src/php` and `templates`, and map each port to its implementers and consumers.
- Add `Validation_Failed_Exception` and any other typed exceptions or result objects in `Domain/Shared/`, with unit tests.

### ✓ Step 2: Convert Player, Club and Team ports
Player, Club and Team Application ports no longer return WP_Error.

- Convert Create/Update_Player_Handler, Player_Registration_Interface, Registration_Service_Interface, Player_Rating_Scheduler_Interface, Club_Input_Validator and Team_Service_Interface.
- Update the `Services/` implementations, the adapters and the tests.

### ✓ Step 3: Convert Competition, Tournament, Finance and Auth ports
The remaining Application ports and handlers are WP_Error-free.

- Convert the Tournament, Competition, Competition_Season_Handler, Finance_Service_Interface and Auth_Service ports and handlers.
- Update the `Services/` implementations (Tournament, Competition, Season, Finance, Competition_Entry), the Admin dispatchers and the tests.

### ✓ Step 4: Add ratchet rule and update docs
A guardrail keeps WP_Error out of Application, and the audit doc records P2-3 as done.

- Add `application.no_wordpress_classes` to `Layer_Rules.php` plus snippet tests, and regenerate the baseline.
- Update the audit doc (P2-3 and APP-8 status).
- Run phpunit, phpcs and phpstan.