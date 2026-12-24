---
sessionId: session-261224-215205-pf8v
---

# Requirements

### Decision
Yes. `templates/admin/includes/season-edit.php` (~776 lines) should only render. The decisions it makes today move into `Season_Modify_Page_View_Model` and its builder `Admin_Competition_Page_Presenter`.

### Logic found in the template that must move
- Error merging: `$vm->errors` / `$vars['errors']` / `$errors` fallbacks, a fake `$validator` stdClass with `err_flds` and `err_msgs`, and `array_search` lookups per field (these break `templates.no_vars_fallback` and the DEL-5 convention).
- General (non-field) errors: `$known_fields` list and de-duplication against `page_message`.
- Add vs modify mode: form action URL, titles, button text, nonce action, breadcrumb HTML, season readonly vs select.
- Season option list, with options disabled when `$competition->get_seasons()` already has them.
- Current grade default (`current_season->grade ?? competition->settings['grade']`), plus `Event_Grade_Lookup::all()` called in the template.
- Expected: the rest of the 776 lines holds the same pattern. Examples are per-field value defaults, checked and selected state, and the available-events checkboxes.

### Out of scope
Changing the form's fields, validation rules or POST handling. Visual output stays identical.

# Technical Design

### Approach
The VM stays `final readonly`. Keep the existing constructor inputs and add derived, display-ready members that the presenter computes. The template reads only `$vm`.

### Proposed Changes
- Add small readonly value objects in `src/php/Admin/View_Models/`:
  - `Season_Form_Field_View` (value, is_invalid, message).
  - `Season_Option_View` (value, label, selected, disabled).
  - `Season_Event_Option_View` (checkbox state and labels).
- Add these members to `Season_Modify_Page_View_Model`:
  - `form_title`, `form_action_url`, `submit_label`, `nonce_action`, `breadcrumb_items` (label and URL arrays; the template escapes them).
  - `is_edit_mode`, `season_name`, `season_options`, `grade_options`.
  - `general_errors` (string[]).
  - `fields` (map field name to `Season_Form_Field_View`).
  - Event options.
- Add a `Season_Modify_Form_Builder`, or private methods in `Admin_Competition_Page_Presenter`. The presenter is preferred if it stays small; otherwise use a builder under `src/php/Admin/Presenters/`. It builds the members above from the competition, current season, seasons, errors and Error_Bag. It uses `Public_Api::manage_url` and `__()`, which are allowed in the Admin layer.
- Use `Error_Bag` as the only error source. Delete the `$vars` and `$errors` fallbacks and the `$validator` shim. Check the controller (`Admin_Competition.php`) passes errors in via the VM.
- Rewrite `season-edit.php` as loops and echoes with `esc_*`. It has no `array_search`, `?? ` defaults, `get_seasons()` calls or `Event_Grade_Lookup` calls.
- Remove the `Event_Grade_Lookup` and `stdClass` imports from the template.

### Risks
- The VM constructor is used in `Admin_Templates_Render_Test`, `Admin_Competition_Delivery_Test` and `Competition_Season_Modify_Admin_Controller_Test`, so new members need defaults or the tests need updating.
- Template output must not change. Compare rendered HTML before and after.
- Do not add baseline entries. Run `composer phpcs` on touched files.

# Testing

- Unit-test the presenter or builder: add mode vs edit mode, field errors, general errors that duplicate the page message, grade default, disabled existing seasons.
- Update `Admin_Templates_Render_Test` to render the template with the new VM.
- Run `./vendor/bin/phpunit` (including the Architecture suite) and `composer phpstan`.

# Delivery Steps

### ✓ Step 1: Move mode, error and header logic into the view model
The VM exposes titles, URLs, breadcrumb, nonce action, general errors and per-field error state.

- Add the value objects and new `Season_Modify_Page_View_Model` members.
- Compute them in `Admin_Competition_Page_Presenter` (or a new builder).
- Use `Error_Bag` as the only error source and remove the `$vars`/`$validator` fallbacks.
- Add presenter unit tests.

### ✓ Step 2: Move field option and value logic into the view model
The VM exposes ready-to-render season, grade, fee, date, setting and event option lists.

- Precompute selected/disabled/checked state and default values (grade default, existing seasons).
- Cover with unit tests.

### ✓ Step 3: Slim season-edit.php to display only
The template only echoes escaped `$vm` values.

- Rewrite `templates/admin/includes/season-edit.php` against the new VM members.
- Update the Render, Delivery and Controller tests.
- Run PHPUnit (including Architecture), PHPStan and PHPCS on touched files.