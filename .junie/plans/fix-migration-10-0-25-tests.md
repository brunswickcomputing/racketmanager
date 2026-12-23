---
sessionId: session-261223-203240-da6u
---

# Analysis

### Current state
Migration_9_7_0 was renamed to `Migration_10_0_25` (`src/php/Infrastructure/Migration/Versions/`), registered last in `Core_Service_Provider` and `tests/Helpers/Migration_Runner_Factory.php`, and the DB version moved 10.0.24 -> 10.0.25. Unit suite: 5 errors + 3 failures.

### Failures and causes
- `Upgrade_Test` (5 errors: `test_run_at_current_dbversion...`, `v10_0_19_adds_date_result_confirmed_column_when_missing`, `v10_0_19_skips_alter...`, `v10_0_21_migrates_orderofplay...`, `v10_0_22_flushes_entity_groups_once...`): the DB mock uses strict `expects()` call counts for `wpdb::query('CREATE TABLE ...')` and `get_results('SELECT id, matchsecretary ...')`. Migration 10.0.25 (the old 9.7.0 body: table creation and matchsecretary clubs migration) now runs for any site starting below 10.0.25, so it adds extra DB calls the mocks did not expect.
- `Upgrade_Test` (2 failures, `v10_0_22_..._group_flush_is_unsupported`, `v10_0_23_updates_serialized_rows...`): asserted `$result->log` lists end at `starting 10.0.24 upgrade`; now there is an extra `starting 10.0.25 upgrade`. Also the `RACKETMANAGER_DBVERSION` stub constant in the test is still `10.0.24` (line 29).
- `Admin_Upgrade_Delivery_Test::test_post_mutation_do_upgrade_redirects_with_flash`: expected flash string embeds the old version/step log.

### Why adding a migration breaks existing tests (explanation)
The tests are not isolated from the migration list. Three coupling points:
1. Log assertions enumerate the full list of steps run from a given start version, so every new tail step changes them.
2. Strict mock call counts on `$wpdb` are shared across all steps; a new step with DB calls (CREATE TABLE, SELECT) from the same start version adds calls.
3. `RACKETMANAGER_DBVERSION` and "current version" fixtures are hardcoded, and Migration_Runner_Factory wires the real step list.
Because 10.0.25 is a heavy step (DDL and data) and sits at the tail, every test that starts below it is affected; a trivial step would only affect log assertions.

# Resolution

### Approach
Update tests so the new step is accounted for explicitly, and reduce future coupling.

1. `tests/Unit/Services/Upgrade_Test.php`: set `RACKETMANAGER_DBVERSION` to `10.0.25`; append `'starting 10.0.25 upgrade'` to each expected log; for the 5 erroring tests, raise `expects()` counts for `query(CREATE TABLE...)` and `get_results(matchsecretary...)` by the amounts migration 10.0.25 adds, or (preferred) use a helper `expect_migration_10_0_25_calls()` that sets up those stubs once.
2. Review `Migration_10_0_25_Test` to confirm its exact DB calls, so the helper and counts match.
3. `Admin_Upgrade_Delivery_Test`: update the expected flash message to the new version/log.
4. Check `Migration_Provider_Test` and `Migration_Runner_Factory` order (10.0.25 last) is asserted correctly.
5. Future-proofing: derive expected logs from a helper (e.g. versions after start) and use `Migration_Runner_Factory` constants rather than literals; keep a short doc note: when adding a migration, update version constant, provider list, log expectations and DB call counts.

# Testing

Run `./vendor/bin/phpunit --testsuite Unit` (expect 0 errors/failures), then `--testsuite Architecture` and `composer phpcs -- <touched files>`. Verify no baseline changes.

# Delivery Steps

### * Step 1: Fix Upgrade_Test for migration 10.0.25
Upgrade_Test passes with the new step.

- Set RACKETMANAGER_DBVERSION to 10.0.25.
- Append 10.0.25 to expected logs.
- Adjust or share DB mock expectations (CREATE TABLE, matchsecretary SELECT) for the 5 erroring tests, based on Migration_10_0_25's actual calls.
- Rerun the file.

###   Step 2: Fix Admin_Upgrade_Delivery_Test and verify suites
Whole Unit suite is green.

- Update the expected flash string in Admin_Upgrade_Delivery_Test.
- Check Migration_Provider_Test and Migration_Runner_Factory ordering.
- Add a short checklist comment on what to update when adding a migration.
- Run Unit and Architecture suites and phpcs on touched files.