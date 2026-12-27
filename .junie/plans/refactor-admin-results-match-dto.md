---
sessionId: session-261227-002602-7erd
---

# Technical Design

### Current Implementation
`src/php/Admin/DTO/Results/Admin_Results_Match_DTO.php` (final readonly). Warnings: `from_query_row` cognitive complexity >15 (many nested isset/elseif chains); `extract_league_name_from_object` (4 returns), `format_point_value` (~8 returns), `normalize_score_string` (4 returns) exceed 3 returns; `'%s - %s'` literal repeated 3 times (lines 184, 263, 407). `calculate_overdue` is also nested and should be checked against the 15 limit.

### Proposed Changes
Behaviour must stay identical; public static `format_point_value` and `normalize_score_string` keep their signatures.

1. **Constant**: `private const string SCORE_FORMAT = '%s - %s';` and a private helper `format_score_pair( string $home, string $away ): string` that uses it. Replace all three usages.
2. **from_query_row**: split into small private static helpers, each with complexity well under 15:
   - `row_int( object $row, string $property ): ?int` (isset + is_numeric + cast), used for `id` and `league_id`.
   - `row_non_empty_string( object $row, string ...$properties ): ?string` returns the first non-empty property; used for league_name (league_name, league_title), match_title (match_title, fixture_title, title), link, confirmed_display, result_overdue_date.
   - `resolve_league_id( object $row, ?object $league ): ?int`, `resolve_league_name( object $row, ?object $league ): ?string`, `resolve_row_score( object $row ): string`.
   - `from_query_row` then just composes these and calls `calculate_overdue`.
3. **extract_league_name_from_object**: build candidates `[ method_exists(...) ? $league->get_name() : null, $league->name ?? null, $league->title ?? null ]` and return the first non-empty via a loop or `array_find`-style helper (PHP 8.4 `array_find`), giving one return plus a null default (<=2 returns).
4. **format_point_value**: split into `format_numeric_string( string $str ): string` (zero check, decimal trimming) and a main method with a `match`/early structure: null->'' ; int/float handled via one `match(true)` returning `$typed`; otherwise delegate. Target <=3 returns each.
5. **normalize_score_string**: extract `match_point_pair( string $trimmed ): ?array` (three regexes looped over a private const array of patterns, `private const array POINT_PAIR_PATTERNS`), and a main method with <=3 returns: empty->''; single number -> format; pair -> format_score_pair; else original.
6. **calculate_overdue**: extract `compute_overdue( string $date, int $hours, ... )` with the try/catch to cut nesting and keep complexity <=15.
7. `extract_fixture_score`: reuse `format_score_pair` and a `format_points_pair( mixed $home, mixed $away ): string` helper shared with the row path (removes duplicated logic).

### Risks
Subtle behaviour: `isset` semantics (null vs empty), `(string)` casts on non-stringable values, and `normalize_score_string` returning the untrimmed original `$score`. Existing tests must pass unchanged.

# Testing

### Validation Approach
- Run existing tests for this DTO (find via `grep Admin_Results_Match_DTO tests/`) and `./vendor/bin/phpunit --testsuite Unit` and `--testsuite Architecture`.
- Add unit cases if missing: row with league_title fallback, title fallbacks, home/away points pair, score strings like `6.00 - 3.00`, `4-2` (unchanged), `6.0-3`, non-numeric points, null/empty inputs, overdue calculation with invalid date.
- Run `composer phpcs -- <file>` and `composer phpstan`; confirm no new baseline entries and IDE inspections clear the warnings.

# Delivery Steps

### ✓ Step 1: Add test coverage and score-format constant
Behaviour is pinned by tests and the duplicated literal is gone.

- Locate/extend unit tests for `Admin_Results_Match_DTO` covering row, fixture, score and point formatting paths.
- Add `SCORE_FORMAT` constant and `format_score_pair()` helper; replace the three `'%s - %s'` usages.
- Run tests.

### ✓ Step 2: Reduce return counts in the three methods
`extract_league_name_from_object`, `format_point_value` and `normalize_score_string` each have 3 or fewer returns.

- Refactor using candidate lists, `format_numeric_string()` helper, `POINT_PAIR_PATTERNS` constant and `match_point_pair()`.
- Keep public signatures and behaviour.
- Run tests.

### ✓ Step 3: Cut cognitive complexity of from_query_row and others
All methods have cognitive complexity of 15 or less.

- Extract `row_int`, `row_non_empty_string`, `resolve_league_id`, `resolve_league_name`, `resolve_row_score` helpers.
- Share the points-pair formatting between row and fixture paths.
- Extract overdue computation from `calculate_overdue`.
- Run phpunit (Unit + Architecture), phpcs and phpstan on the file.