---
sessionId: session-261225-214259-1n62
---

# Requirements

### Overview & Goals
`src/php/Admin/Controllers/Admin_Redirect_Url_Builder.php` is a `final` class with 31 static methods. Reduce it to 30 or fewer, with no change in URL output.

### Scope
- In: moving a cohesive group of builders out of the class, and updating their callers and tests.
- Out: changing URL formats, or converting the static API to instances.

### Functional Requirements
- Every redirect URL produced is identical to today's.
- The class has at most 30 methods, and ideally about 20 so there is headroom.
- The Architecture suite, PHPStan and PHPCS stay green with no new baseline entries.

# Technical Design

### Current Implementation
The class has 4 helpers: `set_resolver`, `get_resolver`, `resolve_screen_url`, and `section_from_page`. It also has `fallback_competition_page` and `preserve_optional_context_params`, plus about 25 public static builders. Many builders are `tournament_*` and share the same `array $query, array $post, ?int ...` signature. They call the shared private helpers.

### Key Decisions
- Split by domain area instead of deleting methods. Extract the `tournament_*` builders (`tournament_draw_view`, `tournament_setup_view`, `tournament_fixture`, `tournament_fixtures` and the others) into a new `Tournament_Redirect_Url_Builder`, `final` and static, in `Admin/Controllers/`.
- The shared helpers need to be reachable from both classes. Move them (`resolve_screen_url`, `get_resolver`, `set_resolver`, `section_from_page`, `preserve_optional_context_params`) into a small `Admin_Redirect_Support` final class, with the three needed by both made public. The alternative is for the new builder to call back into the original class's helpers, which means making those public.
- Keep `set_resolver` working for existing tests by leaving a thin delegating method on the original class.

### Proposed Changes
1. List all 31 method names and group them by domain (tournament, competition, league, club, and so on).
2. Move the tournament group into the new class. The target is a net reduction of at least 10 methods.
3. Update every caller of `Admin_Redirect_Url_Builder::tournament_*` (find them by grep in `src/php/Admin` and `tests`).

### Risks
- Missing a caller, which a PHPStan run will catch.
- Test static state: the resolver is held in a static property, so it must live in only one place.
- The strict `all.no_test_seams` rule means `set_resolver` must not become a test-only addition.

# Testing

### Validation Approach
- Run the existing tests for the builder before and after the move. URL outputs must match.
- Count the methods in the original class (≤30).
- Run `./vendor/bin/phpunit --testsuite Unit` and `--testsuite Architecture`.
- Run `composer phpstan` and `composer phpcs -- <touched files>`.

### Test Changes
- Update the calls in the builder's unit tests to the new class.
- Add a basic test for the new class if the moved methods have no coverage.

# Delivery Steps

### ✓ Step 1: Inventory methods and callers
The 31 methods are grouped and every caller is identified.

- List the methods in `Admin_Redirect_Url_Builder.php` and group them by domain.
- Grep `src/php` and `tests` for callers of each group.
- Pick the group to extract (the `tournament_*` builders).

### ✓ Step 2: Extract builders and shared helpers
The class has 30 or fewer methods and URL output is unchanged.

- Create `Tournament_Redirect_Url_Builder` and `Admin_Redirect_Support` in `Admin/Controllers/`.
- Move the chosen methods and the shared helpers.
- Keep a delegating `set_resolver`.
- Update all callers and the existing tests.

### ✓ Step 3: Verify
Everything is green.

- Run PHPUnit (Unit and Architecture suites).
- Run PHPStan.
- Run PHPCS on the touched files.
- Confirm there are no new baseline entries.