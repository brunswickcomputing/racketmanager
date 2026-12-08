---
sessionId: session-261208-121731-1phk
---

# Requirements

### Overview & Goals
In earlier versions, the `custom` column on the `wp_racketmanager_league_teams` database table stored a PHP serialized string containing detailed standings metrics (sets won, sets allowed, games won, games allowed, rubber breakdowns, etc.). Following the database migration to JSON encoding, accessing `$row->custom` via WordPress's legacy `maybe_unserialize()` failed to decode JSON strings, leading to runtime type errors when passed into `League_Standings_DTO::__construct( ... public ?array $additional_info )`.

Option C elevates these statistics from a loosely-typed, nested `additional_info` array into explicit, strongly-typed first-class properties on `League_Standings_DTO`. This aligns `League_Standings_DTO` directly with `League_Team_Hydration_DTO` and the `League_Team` domain entity, providing compile-time type safety, IDE auto-completion, and seamless duck-typing compatibility for templates and presenters.

### Scope
- **In Scope:**
  - Redefining `League_Standings_DTO` constructor to declare flattened standings properties (`$sets_won`, `$sets_allowed`, `$games_won`, `$games_allowed`, `$sets_shared`, `$straight_set`, `$split_set`, `$no_team`, `$no_player`, `$rubbers_won`, `$rubbers_shared`, `$matches_won`, `$matches_shared`, `$custom`).
  - Adding `from_object()` and `from_array()` static hydration factory methods to `League_Standings_DTO`.
  - Providing backward compatibility for legacy access to `$additional_info`.
  - Updating `League_Team_Repository::find_league_standings` to hydrate DTOs via `League_Standings_DTO::from_object( $row )`.
  - Updating `Dead_Code_Decisions.php` to reflect the updated DTO property roster.
  - Adding comprehensive unit tests for `League_Standings_DTO` and repository mapping.
- **Out of Scope:**
  - Modifying the underlying database schema or SQL queries (the existing SQL already selects `custom`).
  - Rewriting standings calculation algorithms in `Standings_Service`.
  - Refactoring other DTOs or entities in unrelated modules.

### User Stories
- **As a Developer:** I want `League_Standings_DTO` to expose concrete, strongly-typed properties for sets and games statistics so that I have IDE autocompletion, static analysis safety, and do not encounter unexpected string keys or type coercion errors.
- **As a Template/Presenter Author:** I want `$standing->sets_won` and `$standing->games_won` to be directly accessible on standings records so that templates can render standings tables uniformly regardless of whether they receive a `League_Team` entity or a `League_Standings_DTO`.

### Functional Requirements
- `League_Standings_DTO` must accept and store explicit properties for:
  - `sets_won` (int, default 0)
  - `sets_allowed` (int, default 0)
  - `games_won` (int, default 0)
  - `games_allowed` (int, default 0)
  - `sets_shared` (?string, default null)
  - `straight_set` (?array, default null)
  - `split_set` (?array, default null)
  - `no_team` (?string, default null)
  - `no_player` (?string, default null)
  - `rubbers_won` (?int, default null)
  - `rubbers_shared` (?int, default null)
  - `matches_won` (?int, default null)
  - `matches_shared` (?int, default null)
  - `custom` (array, default [])
- Hydration must seamlessly parse both modern JSON strings and legacy PHP serialized strings from `custom`.
- Accessing `$dto->additional_info` must return `$dto->custom` to prevent breakage of any external consumer expecting the previous property name.

### Non-Functional Requirements
- **PHP 8.4 Strict Typing:** All classes must enforce `declare(strict_types=1);` and use constructor property promotion.
- **Domain Purity:** `League_Standings_DTO` must remain in `src/php/Domain/DTO/League/` and cannot depend on WordPress functions, globals, or repository classes.
- **Zero Architectural Debt:** The change must not introduce any new violations into the `Architecture` test suite or modify the baseline without removing debt.

# Technical Design

### Current Implementation
- **`League_Standings_DTO`**: Located at `src/php/Domain/DTO/League/League_Standings_DTO.php`. Currently accepts 14 core properties plus `public ?array $additional_info = null`. It lacks a `from_object` factory, forcing callers to manually instantiate the constructor with 15 arguments.
- **`League_Team_Repository::find_league_standings`**: Executes a query joining `wp_racketmanager_league_teams` and `wp_racketmanager_teams`. It manually instantiates `new League_Standings_DTO(...)`, setting `additional_info: maybe_unserialize( $row->custom )`.
- **`League_Team_Hydration_DTO`**: Located at `src/php/Domain/DTO/Competition/League_Team_Hydration_DTO.php`. Already uses the pattern of unrolling the `custom` column into first-class properties via `Serialized_Column::decode_array()`, providing an established pattern in the codebase.

### Key Decisions
1. **Unroll Known Statistics vs. Keep Nested Object**: Unroll the known standings metrics directly into `League_Standings_DTO` as first-class properties matching `League_Team_Hydration_DTO`.
   - *Rationale:* Standings templates (`templates/standings.php`, `templates/admin/league/standings.php`) already expect direct property access (e.g. `$team->sets_won`). Flattening them provides duck-typing parity between `League_Team` and `League_Standings_DTO` without nested traversal.
2. **Factory Method on DTO**: Introduce `League_Standings_DTO::from_object( object|array $row ): self`.
   - *Rationale:* Encapsulates data coercion, unslashing, and JSON/serialization decoding inside the domain DTO rather than leaking decoding logic across repositories or query services. Follows the established project standard found in `League_Player_Entry_DTO`, `Club_Hydration_DTO`, and `League_Team_Hydration_DTO`.
3. **Preserve Decoded Payload in `$custom`**: Store the complete decoded array in `public array $custom = []`.
   - *Rationale:* Ensures any third-party or future plugin extensions stored in the `custom` column are retained and not lost.
4. **Backward Compatibility via `__get()`**: Provide `__get( 'additional_info' )` returning `$this->custom`.
   - *Rationale:* PHP 8.4 `readonly` classes support `__get()` and `__isset()`. This completely prevents breaking changes for any legacy consumers that accessed `$standing->additional_info`.

### Proposed Changes

#### 1. Domain DTO: `League_Standings_DTO`
Refactor `League_Standings_DTO` constructor parameters:
- Retain existing core identity and standings properties (`$id`, `$league_id`, `$team_id`, `$team_name`, `$season`, `$points`, `$done_matches`, `$won_matches`, `$lost_matches`, `$drawn_matches`, `$rank`, `$rating`, `$profile`, `$status`).
- Replace `$additional_info` with:
  ```php
  public int $sets_won = 0,
  public int $sets_allowed = 0,
  public int $games_won = 0,
  public int $games_allowed = 0,
  public ?string $sets_shared = null,
  public ?array $straight_set = null,
  public ?array $split_set = null,
  public ?string $no_team = null,
  public ?string $no_player = null,
  public ?int $rubbers_won = null,
  public ?int $rubbers_shared = null,
  public ?int $matches_won = null,
  public ?int $matches_shared = null,
  public array $custom = [],
  ```
- Implement `from_object( object|array $data ): self`:
  - Normalizes row to an associative array.
  - Decodes `$row['custom']` using `Serialized_Column::decode_array()` and `Serialized_Column::unslash()`.
  - Calculates `$points = (float) ( $row['points_plus'] ?? 0 ) + (float) ( $row['add_points'] ?? 0 )`.
  - Maps `drawn_matches` from `draw_matches`.
  - Maps `profile` using `Team_Profile::tryFrom( (int) ( $row['profile'] ?? 0 ) ) ?? Team_Profile::ACTIVE`.
  - Extracts stats fields with fallbacks to defaults.
- Implement `__get()` and `__isset()` for `additional_info`.

#### 2. Infrastructure: `League_Team_Repository`
Update `League_Team_Repository::find_league_standings`:
```php
return array_map(
    static fn( object $row ): League_Standings_DTO => League_Standings_DTO::from_object( $row ),
    $rows
);
```

#### 3. Architecture Governance: `Dead_Code_Decisions.php`
Update `Dead_Code_Decisions::verified_members()`:
- Update entry for `Racketmanager\Domain\DTO\League\League_Standings_DTO`.
- Replace `$additional_info` with the flattened properties rendered by templates or view models (`$drawn_matches`, `$sets_won`, `$sets_allowed`, `$games_won`, `$games_allowed`, etc.).

### Data Models / Contracts

```php
namespace Racketmanager\Domain\DTO\League;

use Racketmanager\Domain\Enums\Team_Profile;
use Racketmanager\Domain\Shared\Serialized_Column;

readonly class League_Standings_DTO {
    public function __construct(
        public int $id,
        public int $league_id,
        public int $team_id,
        public string $team_name,
        public int $season,
        public float $points,
        public int $done_matches,
        public int $won_matches,
        public int $lost_matches,
        public int $drawn_matches,
        public int $rank,
        public float $rating,
        public Team_Profile $profile,
        public string $status,
        public int $sets_won = 0,
        public int $sets_allowed = 0,
        public int $games_won = 0,
        public int $games_allowed = 0,
        public ?string $sets_shared = null,
        public ?array $straight_set = null,
        public ?array $split_set = null,
        public ?string $no_team = null,
        public ?string $no_player = null,
        public ?int $rubbers_won = null,
        public ?int $rubbers_shared = null,
        public ?int $matches_won = null,
        public ?int $matches_shared = null,
        public array $custom = [],
    ) {}

    public static function from_object( object|array $data ): self {
        // Hydration logic utilizing Serialized_Column::decode_array()
    }

    public static function from_array( array $data ): self {
        return self::from_object( $data );
    }

    public function __get( string $name ): mixed {
        if ( 'additional_info' === $name ) {
            return $this->custom;
        }
        return null;
    }

    public function __isset( string $name ): bool {
        return 'additional_info' === $name && ! empty( $this->custom );
    }
}
```

### File Structure
- **Modified:**
  - `src/php/Domain/DTO/League/League_Standings_DTO.php` — Flattened stats properties and `from_object()` factory.
  - `src/php/Repositories/League_Team_Repository.php` — Hydration delegation in `find_league_standings()`.
  - `tests/Architecture/Support/Dead_Code_Decisions.php` — Update verified members catalog.
  - `tests/Unit/Repositories/League_Team_Repository_DTO_Mapping_Test.php` — Add repository test case for `find_league_standings`.
- **Added:**
  - `tests/Unit/Domain/DTO/League/League_Standings_DTO_Test.php` — Dedicated unit test suite for the DTO.

### Risks & Mitigations
- **Risk:** Existing callers or third-party code might read `$standing->additional_info`.
  - *Mitigation:* Implement `__get()` and `__isset()` specifically handling `additional_info`, returning `$this->custom`.
- **Risk:** Inconsistent column naming between DB (`draw_matches`, `points_plus` + `add_points`) and DTO (`drawn_matches`, `points`).
  - *Mitigation:* The `from_object()` factory centralizes the conversion and mapping logic with robust fallback coercion.
- **Risk:** Architecture suite dead-code rule failure if public properties on DTO are only accessed in templates.
  - *Mitigation:* Keep `Dead_Code_Decisions.php` verified members list in sync with the DTO's public properties.

# Testing

### Validation Approach
Automated tests will validate:
1. Pure unit tests for `League_Standings_DTO` instantiation and factory hydration with diverse inputs (JSON, serialized string, empty values, missing fields).
2. Repository integration-style unit tests verifying that `League_Team_Repository::find_league_standings` accurately parses database rows into `League_Standings_DTO` objects.
3. Architecture test suite (`./vendor/bin/phpunit --testsuite Architecture`) ensuring no architectural boundaries or dead-code rules are violated.
4. Full PHPUnit test suite execution (`./vendor/bin/phpunit`) verifying zero regressions.

### Key Scenarios
- **Scenario 1: Hydration with JSON custom string**
  - Database row with `custom` set to `'{"sets_won":14,"sets_allowed":6,"games_won":110,"games_allowed":75}'`.
  - Verify `sets_won === 14`, `sets_allowed === 6`, `games_won === 110`, `games_allowed === 75`.
- **Scenario 2: Hydration with legacy serialized custom string**
  - Database row with `custom` set to `serialize(['sets_won' => 8, 'sets_allowed' => 4])`.
  - Verify `sets_won === 8`, `sets_allowed === 4`.
- **Scenario 3: Backward compatibility property access**
  - Access `$standing->additional_info` on a hydrated DTO.
  - Verify it returns the array containing the custom decoded statistics.
- **Scenario 4: Repository mapping via `find_league_standings`**
  - Mock `$wpdb->get_results` to return rows representing team standings with JSON `custom` column.
  - Call `find_league_standings(league_id: 1, season: 2026)`.
  - Verify result is an array of `League_Standings_DTO` instances with all flattened properties populated.

### Edge Cases
- Null or empty string for `custom` column (should cleanly yield defaults: `0` for integer stats and `[]` for `$custom`).
- Malformed JSON / corrupted serialized string in `custom` (should fallback gracefully to defaults without exceptions).
- Missing optional stats keys in `custom` (e.g. `sets_shared`, `split_set`).
- Zero vs null handling for rank, points, and stats.

### Test Changes
- **New Test File:** `tests/Unit/Domain/DTO/League/League_Standings_DTO_Test.php`
- **Updated Test File:** `tests/Unit/Repositories/League_Team_Repository_DTO_Mapping_Test.php` (add tests for `find_league_standings`)

# Delivery Steps

### ✓ Step 1: Refactor League_Standings_DTO with flattened stats and factory methods
`League_Standings_DTO` exposes typed first-class statistics properties with default values, supports hydration via `from_object()`/`from_array()`, and maintains backwards compatibility for `$additional_info`.

- Update `src/php/Domain/DTO/League/League_Standings_DTO.php` to declare flattened statistics properties matching `League_Team_Hydration_DTO`:
  - `public int $sets_won = 0`
  - `public int $sets_allowed = 0`
  - `public int $games_won = 0`
  - `public int $games_allowed = 0`
  - `public ?string $sets_shared = null`
  - `public ?array $straight_set = null`
  - `public ?array $split_set = null`
  - `public ?string $no_team = null`
  - `public ?string $no_player = null`
  - `public ?int $rubbers_won = null`
  - `public ?int $rubbers_shared = null`
  - `public ?int $matches_won = null`
  - `public ?int $matches_shared = null`
  - `public array $custom = []`
- Implement `League_Standings_DTO::from_object( object|array $row ): self` and `from_array( array $data ): self` utilizing `Serialized_Column::decode_array()` and `Serialized_Column::unslash()` to extract and cast known stats while preserving the complete decoded array in `$custom`.
- Implement backwards compatibility via `__get()` and `__isset()` for `additional_info`, allowing existing code that reads `$standing->additional_info` to access `$this->custom` without warnings or breaking changes.

### ✓ Step 2: Update repository hydration and architecture governance
`League_Team_Repository::find_league_standings` delegates row hydration to `League_Standings_DTO::from_object`, and dead-code architecture declarations match the new DTO signature.

- Refactor `League_Team_Repository::find_league_standings( int $league_id, int $season ): array` in `src/php/Repositories/League_Team_Repository.php` to hydrate rows using `League_Standings_DTO::from_object( $row )`, eliminating inline DTO property construction.
- Update `tests/Architecture/Support/Dead_Code_Decisions.php` for `League_Standings_DTO` to retire the dead `$additional_info` member exemption and register the newly introduced public properties that are rendered in templates (`$sets_won`, `$sets_allowed`, `$games_won`, `$games_allowed`, etc.).
- Validate that the Architecture test suite (`./vendor/bin/phpunit --testsuite Architecture`) passes with zero violations.

### ✓ Step 3: Implement automated tests and verify suite integrity
Unit tests verify comprehensive DTO hydration across JSON, legacy serialized strings, empty values, and repository queries.

- Create `tests/Unit/Domain/DTO/League/League_Standings_DTO_Test.php` covering:
  - Direct constructor instantiation with default and custom values.
  - `from_object()` with DB `stdClass` containing JSON-encoded `custom` column.
  - `from_object()` with legacy PHP-serialized `custom` column.
  - `from_object()` with empty, null, and malformed `custom` payloads.
  - Backwards-compatibility checks for `$dto->additional_info` via `__get()` and `isset()`.
- Add test coverage in `tests/Unit/Repositories/League_Team_Repository_DTO_Mapping_Test.php` verifying that `find_league_standings` maps SQL result rows containing JSON `custom` fields into fully populated `League_Standings_DTO` instances.
- Run the full test suite (`./vendor/bin/phpunit`) to confirm zero regressions.