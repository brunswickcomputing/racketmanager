### Database Schematic

The Racketmanager plugin uses a series of custom tables to manage sports leagues, tournaments, clubs, teams, and matches. Below is a Mermaid entity-relationship diagram showing how these tables are linked.

```mermaid
erDiagram
    COMPETITIONS ||--o{ EVENTS : "has"
    COMPETITIONS ||--o{ COMPETITIONS_SEASONS : "belongs to"
    SEASONS ||--o{ COMPETITIONS_SEASONS : "includes"
    EVENTS ||--o{ LEAGUES : "has"
    LEAGUES ||--o{ LEAGUE_TEAMS : "contains"
    LEAGUES ||--o{ MATCHES : "scheduled in"
    TEAMS ||--o{ LEAGUE_TEAMS : "assigned to"
    CLUBS ||--o{ TEAMS : "owns"
    CLUBS ||--o{ CLUB_PLAYERS : "has"
    CLUBS ||--o{ CLUB_ROLES : "managed by"
    PLAYERS ||--o{ CLUB_PLAYERS : "belongs to"
    PLAYERS ||--o{ TEAM_PLAYERS : "plays for"
    TEAMS ||--o{ TEAM_PLAYERS : "consists of"
    MATCHES ||--o{ RUBBERS : "split into"
    RUBBERS ||--o{ RUBBER_PLAYERS : "played by"
    PLAYERS ||--o{ RUBBER_PLAYERS : "identified as"
    MATCHES ||--o{ RESULTS_REPORT : "has"
    MATCHES ||--o{ RESULTS_CHECKER : "validated by"
    COMPETITIONS ||--o{ CHARGES : "generates"
    CHARGES ||--o{ INVOICES : "billed as"
    CLUBS ||--o{ INVOICES : "pays"
    TOURNAMENTS ||--o{ TOURNAMENT_ENTRIES : "has"
    COMPETITIONS ||--o{ TOURNAMENTS : "includes"
    PLAYERS ||--o{ TOURNAMENT_ENTRIES : "enters"

    TOURNAMENTS {
        int id PK
        string name
        int competition_id FK
        string season
        int venue FK
        date date_end
        date date_closing
        date date_withdrawal
        date date_open
        date date_start
        string competition_code
        string grade
        int num_entries
        int numcourts
        time starttime
        time timeincrement
        longtext orderofplay "JSON"
        longtext information "JSON"
    }

    TOURNAMENT_ENTRIES {
        int id PK
        int tournament_id FK
        int player_id FK
        int status
        decimal fee
        int club_id FK
    }

    INVOICES {
        int id PK
        int charge_id FK
        int club_id FK
        int player_id FK
        int invoice_number
        string status
        decimal amount
        date date
        date date_due
        string payment_reference
        string purchase_order
        longtext details "JSON"
    }

    RESULTS_REPORT {
        int id PK
        int match_id FK
        blob result_object "JSON"
    }

    LEAGUE_TEAMS {
        int id PK
        int team_id FK
        int league_id FK
        string season
        float points_plus
        float points_minus
        int rank
        int captain FK
        longtext custom "JSON"
    }

    MATCHES {
        int id PK
        int league_id FK
        string season
        int home_team FK
        int away_team FK
        datetime date
        string home_points
        string away_points
        int winner_id
        int status
        int post_id
        longtext custom "JSON"
        longtext comments "JSON"
    }

    RUBBERS {
        int id PK
        int match_id FK
        int rubber_number
        string home_points
        string away_points
        int winner_id
        int loser_id
        int status
        longtext custom "JSON"
    }

    TEAMS {
        int id PK
        int club_id FK
        string title
        string status
        string logo
        string stadium
        tinyint home
        longtext roster "JSON"
        longtext custom "JSON"
        string type
        string team_type
    }

    LEAGUES {
        int id PK
        int event_id FK
        string title
        longtext settings "JSON"
        longtext seasons "JSON"
        string sequence
    }

    EVENTS {
        int id PK
        int competition_id FK
        string name
        string type
        int num_sets
        int num_rubbers
        longtext settings "JSON"
        longtext seasons "JSON"
    }

    COMPETITIONS {
        int id PK
        string name
        longtext settings "JSON"
        longtext seasons "JSON"
        string type
        string age_group
    }

    CLUB_PLAYERS {
        int id PK
        int club_id FK
        int player_id FK
        datetime created_date
    }

    TEAM_PLAYERS {
        int id PK
        int team_id FK
        int player_id FK
    }

    RUBBER_PLAYERS {
        int id PK
        int rubber_id FK
        int player_id FK
        int club_player_id FK
        string player_team
    }
```

#### Key Relationships and Structure:
*   **Hierarchy**: A `Competition` contains multiple `Events`, which in turn contain `Leagues`. `Leagues` are the containers for `Matches` (fixtures) for a specific season.
*   **Teams and Clubs**: Every `Team` belongs to a `Club`. A `Team` is entered into a `League` via the `league_teams` table, which also tracks league-specific standings (points, rank).
*   **Matches and Rubbers**: A `Match` (Fixture) is composed of multiple `Rubbers` (individual games). The `rubber_players` table tracks which specific players played in which rubber.
*   **Players**: Players are linked to `Clubs` (via `club_players`) and `Teams` (via `team_players`). Most player IDs refer to the standard WordPress `users` table.
*   **Financials**: `Charges` are generated based on `Competitions`, and `Invoices` are issued to `Clubs` or `Players`.
*   **Tournaments**: Independent of the league structure, `Tournaments` are linked to `Competitions` and track individual player `entries`.

Note: In the codebase, the table name for `LEAGUES` is often referenced as `racketmanager` or `racketmanager_leagues` through the `$wpdb` global (`$wpdb->racketmanager` and `$wpdb->racketmanager_leagues`).

### Strict JSON Persistence & Zero PHP Serialization

Starting in database version **10.0.22 / 10.0.23**, the Racketmanager persistence layer enforces **strict JSON encoding** for all semi-structured table columns. PHP serialization (`serialize()`, `unserialize()`, `maybe_serialize()`, `maybe_unserialize()`) has been completely eradicated across all custom database tables, entity hydration, repositories, and asynchronous domain event queues. The only exception is standard WordPress core options stored in the WordPress `wp_options` table.

#### Semi-Structured JSON Columns
The following custom table columns strictly store valid JSON strings (or NULL/empty strings when unpopulated):
*   `racketmanager_competitions`: `settings`, `seasons`
*   `racketmanager_events`: `settings`, `seasons`
*   `racketmanager_leagues` (and `$wpdb->racketmanager`): `settings`, `seasons`
*   `racketmanager_tournaments`: `orderofplay`, `information` (Note: tournaments stores `orderofplay` and `information`, not `settings`)
*   `racketmanager_teams`: `roster`, `custom`
*   `racketmanager_league_teams`: `custom`
*   `racketmanager_matches`: `comments`, `custom`
*   `racketmanager_rubbers`: `custom`
*   `racketmanager_results_report`: `result_object`
*   `racketmanager_invoices`: `details`

#### Asynchronous Domain Event Queue
Async domain events dispatched via `Wordpress_Async_Domain_Event_Queue` are encoded as typed JSON envelopes through `Domain_Event_Serializer_Interface` / `Json_Domain_Event_Serializer` (storing `event_class`, `event_version`, `occurred_on`, and typed `payload`) rather than serialized PHP object strings.

#### Database Migration Tooling (`wp racketmanager migrate-serialized-data`)
An idempotent WP-CLI batch migration command is provided to convert any legacy PHP-serialized database records (`a:...`, `s:...`, `O:...`) to valid JSON:
```bash
# Preview changes without modifying the database:
wp racketmanager migrate-serialized-data --dry-run

# Run migration across all target tables with custom batch size:
wp racketmanager migrate-serialized-data --batch-size=500

# Run migration for a specific table:
wp racketmanager migrate-serialized-data --table=matches
```

#### Upgrade Execution, Cache Versioning & Operational Guidance
*   **Admin-Triggered Upgrade Process**: Schema and database upgrades (`Upgrade::run()`) do not run automatically during normal requests. When the stored database version (`dbversion`) is lower than `RACKETMANAGER_DBVERSION`, opening any RacketManager admin page will display the upgrade screen (`Admin_Upgrade`), and the upgrade is executed when the administrator submits the upgrade form (`doUpgrade`).
*   **Frontend Visibility Gap**: Because runtime entity hydration strictly uses `Json_Column` (which treats non-JSON strings as `null`), front-end requests executed between deploying code and running the upgrade would see `null` for any legacy PHP-serialized columns.
*   **Recommended Deployment & CLI Workflow**: Always take a database backup before upgrading. Run the WP-CLI migration command immediately after deploying new code to eliminate the visibility gap and migrate data without web server timeout constraints:
    ```bash
    # 1. Take a database backup:
    wp db export pre-migration-backup.sql

    # 2. Preview the migration:
    wp racketmanager migrate-serialized-data --dry-run

    # 3. Perform the migration across all custom tables:
    wp racketmanager migrate-serialized-data --batch-size=1000
    ```
*   **Version Upgrade Sequence in `Upgrade::run()`**:
    1. **10.0.20 & 10.0.21**: Historical column migrations for competitions, events, leagues, and tournaments (safely migrated to JSON via `Serialized_Data_Migration_Service`).
    2. **10.0.22**: Flushes WordPress object cache entity groups (`tournaments`, `clubs`, `players`, `competitions`, `leagues`) to purge legacy serialized instances before table data migration.
    3. **10.0.23**: Runs comprehensive `Serialized_Data_Migration_Service::migrate_all( 500, false )` across all remaining custom tables, throwing a `RuntimeException` with error details if any record fails migration.
*   **Architectural Guardrail**: Guardrail rule `repositories.no_php_serialize` in `tests/Architecture/Rules/Layer_Rules.php` strictly forbids any call to `serialize()`, `unserialize()`, `maybe_serialize()`, or `maybe_unserialize()` across all production code in `src/php/` (including Repositories, Infrastructure, Services, Admin, Application, Domain, and Presentation), with a narrow exception scoped strictly to `Serialized_Data_Migration_Service.php` for database upgrades.
