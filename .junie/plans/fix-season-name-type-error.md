---
sessionId: session-261224-102413-hnz3
---

# Analysis

### Issue 1 (production fatal)
`Competition_Shortcode_Presenter::present_header()` (line ~307) passes `$competition_season['name'] ?? ''` to `Competition_Header_View_Model::__construct()`, whose `$current_season_name` is `string` under `strict_types`. Season names loaded from stored data are ints (e.g. 2025), so a TypeError is thrown and the competition shortcode crashes.

Fix: cast `(string) ( $competition_season['name'] ?? '' )` in the presenter. `League_Archive_Presenter` already does this. Also check other presenters/view models that take season names the same way.

### Issue 2 (auditor trace)
`Dead_Code_Auditor::collect_declarations()` deliberately throws `RuntimeException` when `src/php` has no PHP files. The trace comes from a test using an `empty_root` fixture that runs `tests/Architecture/Tools/audit_dead_code.php` as a subprocess. The exception is expected behaviour, not a product bug, and the stderr output is just noise. Optional: make the CLI tool catch it and exit non-zero with a clean message, instead of a fatal trace, and have the test assert on the exit code and message.

# Delivery Steps

### ✓ Step 1: Cast season name in Competition_Shortcode_Presenter
Shortcode renders without TypeError when season name is numeric.

- Cast to string at the `current_season_name:` argument in `present_header()`.
- Grep other presenters passing `['name']` into string-typed view model params and cast where needed.
- Add a unit test for the presenter with an int season name (2025).

### ✓ Step 2: Tidy audit_dead_code CLI error handling
The CLI reports a clean error instead of an uncaught fatal trace.

- Wrap `scan()` in `tests/Architecture/Tools/audit_dead_code.php` in try/catch for RuntimeException; print the message to STDERR and exit 1.
- Confirm the related empty_root test still passes.
- Run `./vendor/bin/phpunit` and `composer phpcs -- <touched files>`.