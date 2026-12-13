---
sessionId: session-261212-102413-ywqk
---

# Requirements

### Current task: fix deprecation in Auth_Service_Test
`tests/Unit/Application/Login/Services/Auth_Service_Test.php` assigns `$this->option_service` (a `Site_Info_Interface` mock, since P1-7) without declaring the property, causing 18 PHP 8.2+ "dynamic property" deprecations. Declare a typed property and rename it to match its type. Other tests in the report are unaffected.

### Overview
P1-7 closed forbidden `use` statements in `Application/`, but five Application ports still name Admin types in docblocks (APP-3 follow-up debt). Remove them so Application ports reference only Application/Domain types.

### Remaining references (src/php/Application)
- `Admin/Ports/Draw_Action_Dispatcher_Interface` -> `Admin\DTO\Championship\Draw_Action_Response_DTO`
- `Admin/Ports/Tournament_Action_Dispatcher_Interface` -> `Admin\DTO\Tournament_Action_Result_DTO`
- `Admin/Ports/Tournament_Contact_Action_Dispatcher_Interface` -> `Admin\DTO\Tournament_Contact_Action_Result_DTO`
- `Admin/Ports/Tournament_Draw_Admin_Controller_Interface` -> `Admin\View_Models\Tournament_Draw_Page_View_Model` (no @todo marker)
- `Tournament/Ports/Tournament_Fixtures_Admin_Service_Interface` -> `Admin\DTO\Tournament\Tournament_Fixtures_Data_DTO`

### Acceptance
- No `Racketmanager\Admin\` string anywhere in `src/php/Application`, including docblocks; no `@todo APP-3` left on these ports.
- Behaviour unchanged; ports regain precise native return types where feasible.
- Audit caveat and APP-3 row updated; rule scanning docblocks is not required.

# Technical Design

### Key Decisions
- Move the four transport DTOs and the page view model to `Application\Admin\DTO\...` (existing home of `Action_Result_DTO`), keeping class names; update `use` statements in Admin controllers, dispatchers, templates and tests.
- If the view model depends on Admin-only types, keep it in `Admin\View_Models` and have the port return an Application-side array/DTO that the Admin bridge wraps instead.
- Replace `object` + `@phpstan-return` with native return types on the five interfaces and implementers.

### Risks
- Many usages (grep each class name first); templates referencing class names; PHPStan baseline entries may shrink, never grow.
- Do not add Architecture baseline entries.

# Testing

- Grep confirms zero `Racketmanager\Admin\` in `src/php/Application`.
- `./vendor/bin/phpunit` full run, `./vendor/bin/phpunit --testsuite Architecture`, `composer phpstan`, `composer phpcs -- <touched files>`.

# Delivery Steps

### ✓ Step 1: Declare typed property in Auth_Service_Test
The 18 deprecations disappear.

- In `Auth_Service_Test.php` add `private Site_Info_Interface&MockObject $site_info;` (plus `$renderer` typing if undeclared) and rename `$this->option_service` to `$this->site_info` throughout.
- Grep `tests/Unit` for other undeclared `option_service` properties on Site_Info/Option mocks and fix likewise.
- Run the test file, then full PHPUnit; confirm zero deprecations from it and PHPCS clean.

### ✓ Step 2: Move action result DTOs to Application
The three Action/Contact/Draw result DTOs live under `Application\Admin\DTO` and their ports use native types.

- Move `Tournament_Action_Result_DTO`, `Tournament_Contact_Action_Result_DTO`, `Draw_Action_Response_DTO` and update namespaces/usages/tests.
- Update the three dispatcher interfaces and implementers; remove `@todo APP-3`.

### ✓ Step 3: Move fixtures data DTO and draw page view model
`Tournament_Fixtures_Data_DTO` and the draw page view model are no longer referenced from Application as Admin types.

- Move or wrap per Key Decisions; update `Tournament_Fixtures_Admin_Service_Interface` and `Tournament_Draw_Admin_Controller_Interface`.
- Update Admin controllers, templates and unit tests.

### ✓ Step 4: Verify and update docs
Application has no Admin references and docs reflect it.

- Grep check; remove the P1-7 caveat and APP-3 debt notes in the audit and `.junie/guidelines.md`.
- Run PHPUnit, Architecture suite, PHPStan, PHPCS.