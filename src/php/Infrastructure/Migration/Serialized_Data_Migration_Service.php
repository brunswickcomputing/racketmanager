<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration;

use InvalidArgumentException;
use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;
use Random\RandomException;
use RuntimeException;
use SplObjectStorage;
use stdClass;
use wpdb;

/**
 * Service to migrate legacy PHP serialized column data to JSON format across custom tables.
 */
class Serialized_Data_Migration_Service {

    /**
     * Target tables and their semi-structured columns to migrate.
     *
     * @var array<string, array{suffix: string, columns: string[], property?: string}>
     */
    public const array TARGET_TABLES = [
        'competitions'   => [
            'suffix'  => 'racketmanager_competitions',
            'columns' => [ 'settings', 'seasons' ],
        ],
        'events'         => [
            'suffix'  => 'racketmanager_events',
            'columns' => [ 'settings', 'seasons' ],
        ],
        'leagues'        => [
            'suffix'   => 'racketmanager_leagues',
            'property' => 'racketmanager',
            'columns'  => [ 'settings', 'seasons' ],
        ],
        'tournaments'    => [
            'suffix'  => 'racketmanager_tournaments',
            'columns' => [ 'orderofplay', 'information' ],
        ],
        'teams'          => [
            'suffix'  => 'racketmanager_teams',
            'columns' => [ 'roster' ],
        ],
        'league_teams'   => [
            'suffix'  => 'racketmanager_league_teams',
            'columns' => [ 'custom' ],
        ],
        'matches'        => [
            'suffix'  => 'racketmanager_matches',
            'columns' => [ 'comments', 'custom' ],
        ],
        'rubbers'        => [
            'suffix'  => 'racketmanager_rubbers',
            'columns' => [ 'custom' ],
        ],
        'results_report' => [
            'suffix'  => 'racketmanager_results_report',
            'columns' => [ 'result_object' ],
        ],
        'invoices'       => [
            'suffix'  => 'racketmanager_invoices',
            'columns' => [ 'details' ],
        ],
    ];

    /**
     * Database connection.
     *
     * @var wpdb
     */
    private wpdb $wpdb;

    /**
     * Serialized_Data_Migration_Service constructor.
     *
     * @param wpdb $wpdb WordPress database object.
     */
    public function __construct( wpdb $wpdb ) {
        $this->wpdb = $wpdb;
    }

    /**
     * Resolves the full table name for a table configuration definition.
     *
     * @param array{suffix: string, columns: string[], property?: string} $def Table definition.
     *
     * @return string Full database table name.
     */
    public function resolve_table_name( array $def ): string {
        $db = $this->require_wpdb();
        if ( isset( $def['property'] ) && ! empty( $db->{$def['property']} ) ) {
            return (string) $db->{$def['property']};
        }
        $prefix = $db->prefix ?? 'wp_';
        return $prefix . $def['suffix'];
    }

    /**
     * Finds target table definition matching a user-provided table name or filter.
     *
     * @param string $input Table filter string (e.g. key, suffix, or full table name).
     * @return array{key: string, table_name: string, columns: string[]}|null
     */
    public function find_target_table( string $input ): ?array {
        $db             = $this->require_wpdb();
        $trimmed        = strtolower( trim( $input ) );
        $prefix         = strtolower( $db->prefix ?? 'wp_' );
        $without_prefix = str_starts_with( $trimmed, $prefix ) ? substr( $trimmed, strlen( $prefix ) ) : $trimmed;

        foreach ( self::TARGET_TABLES as $key => $def ) {
            $table_name = $this->resolve_table_name( $def );
            $full_name  = strtolower( $table_name );
            if (
                strtolower( $key ) === $trimmed
                || strtolower( $def['suffix'] ) === $trimmed
                || $full_name === $trimmed
                || strtolower( $def['suffix'] ) === $without_prefix
                || ( isset( $def['property'] ) && strtolower( $def['property'] ) === $trimmed )
            ) {
                return [
                    'key'        => $key,
                    'table_name' => $table_name,
                    'columns'    => $def['columns'],
                ];
            }
        }

        return null;
    }

    /**
     * Migrates all or filtered target tables from serialized PHP to JSON.
     *
     * @param int           $batch_size        Number of rows to process per batch.
     * @param bool          $dry_run           When true, simulates migration without writing changes.
     * @param callable|null $progress_callback Optional callback: fn(string $table, int $scanned, int $total, int $migrated).
     * @param string|null   $table_filter      Optional single table filter.
     * @return Migration_Summary
     *
     * @throws InvalidArgumentException | RandomException When the table filter specifies an unknown table.
     */
    public function migrate_all(
        int $batch_size = 100,
        bool $dry_run = false,
        ?callable $progress_callback = null,
        ?string $table_filter = null
    ): Migration_Summary {
        $tables_to_migrate = [];

        if ( null !== $table_filter && '' !== trim( $table_filter ) ) {
            $matched = $this->find_target_table( $table_filter );
            if ( null === $matched ) {
                throw new InvalidArgumentException( esc_html( sprintf( 'Unknown target table: %s', $table_filter ) ) );
            }
            $tables_to_migrate[ $matched['key'] ] = [
                'table_name' => $matched['table_name'],
                'columns'    => $matched['columns'],
            ];
        } else {
            foreach ( self::TARGET_TABLES as $key => $def ) {
                $tables_to_migrate[ $key ] = [
                    'table_name' => $this->resolve_table_name( $def ),
                    'columns'    => $def['columns'],
                ];
            }
        }

        $total_scanned         = 0;
        $total_migrated_rows   = 0;
        $total_migrated_fields = 0;
        $all_errors            = [];
        $table_results         = [];

        foreach ( $tables_to_migrate as $target ) {
            $result = $this->migrate_table(
                $target['table_name'],
                $target['columns'],
                $batch_size,
                $dry_run,
                $progress_callback
            );

            $table_results[ $target['table_name'] ] = $result;
            $total_scanned                         += $result->scanned_rows;
            $total_migrated_rows                   += $result->migrated_rows;
            $total_migrated_fields                 += $result->migrated_fields;
            if ( ! empty( $result->errors ) ) {
                $all_errors = array_merge( $all_errors, $result->errors );
            }
        }

        return new Migration_Summary(
            $dry_run,
            $total_scanned,
            $total_migrated_rows,
            $total_migrated_fields,
            $all_errors,
            $table_results
        );
    }

    /**
     * Migrates specified columns for a single table.
     *
     * @param string        $table Full table name.
     * @param string[]      $columns Candidate columns.
     * @param int           $batch_size Batch size for pagination.
     * @param bool          $dry_run Whether to simulate without saving.
     * @param callable|null $progress_callback Optional progress callback.
     *
     * @return Migration_Table_Result
     * @throws RandomException When the table cannot be migrated.
     */
    public function migrate_table(
        string $table,
        array $columns,
        int $batch_size = 100,
        bool $dry_run = false,
        ?callable $progress_callback = null
    ): Migration_Table_Result {
        $db = $this->require_wpdb();
        try {
            return $this->migrate_table_checked( $db, $table, $columns, $batch_size, $dry_run, $progress_callback );
        } catch ( Migration_Read_Failed_Exception $e ) {
            return new Migration_Table_Result(
                table: $table,
                errors: array( sprintf( 'Table %s: query failed: %s', $table, $e->getMessage() ) )
            );
        }
    }

    /**
     * Migrates a table, throwing when a raw read query fails.
     *
     * @param wpdb          $db Database connection.
     * @param string        $table Full table name.
     * @param string[]      $columns Candidate columns.
     * @param int           $batch_size Batch size.
     * @param bool          $dry_run Whether to skip writes.
     * @param callable|null $progress_callback Progress callback.
     *
     * @return Migration_Table_Result
     * @throws RandomException If the table migration fails.
     * @throws Migration_Read_Failed_Exception When a database read fails.
     */
    private function migrate_table_checked(
        wpdb $db,
        string $table,
        array $columns,
        int $batch_size,
        bool $dry_run,
        ?callable $progress_callback
    ): Migration_Table_Result {
        $result = $this->check_table_preconditions( $db, $table, $columns );

        if ( null === $result ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
            $total_rows = (int) $db->get_var( "SELECT COUNT(*) FROM `$table`" );
            $this->assert_read_succeeded( $db );
            if ( 0 === $total_rows ) {
                $result = new Migration_Table_Result(
                    table: $table,
                    scanned_rows: 0,
                    migrated_rows: 0,
                    migrated_fields: 0,
                    message: 'Table is empty'
                );
            } else {
                $valid_columns = $this->get_valid_columns( $db, $table, $columns );
                $result        = $this->migrate_table_batches(
                    $db,
                    $table,
                    $valid_columns,
                    $total_rows,
                    $batch_size,
                    $dry_run,
                    $progress_callback
                );
            }
        }

        return $result;
    }

    /**
     * Checks whether a table exists and is ready for migration.
     *
     * @param wpdb     $db Database connection used to inspect the table.
     * @param string   $table Table name to validate.
     * @param string[] $columns Candidate column names to validate for migration.
     *
     * @return Migration_Table_Result|null A skip result when the table is missing, a readiness result when validation fails, or null when the table is ready.
     * @throws Migration_Read_Failed_Exception When a database read fails.
     */
    private function check_table_preconditions( wpdb $db, string $table, array $columns ): ?Migration_Table_Result {
        $table_exists = $db->get_var( $db->prepare( 'SHOW TABLES LIKE %s', $table ) );
        $this->assert_read_succeeded( $db );
        if ( ! $table_exists ) {
            return new Migration_Table_Result(
                table: $table,
                skipped: true,
                message: 'Table does not exist'
            );
        }

        $valid_columns = $this->get_valid_columns( $db, $table, $columns );
        return $this->validate_table_readiness( $db, $table, $valid_columns );
    }

    /**
     * Executes paginated batch migration over table rows.
     *
     * @param wpdb          $db                WordPress database instance.
     * @param string        $table             Full table name.
     * @param string[]      $valid_columns     Validated columns to migrate.
     * @param int           $total_rows        Total row count in the table.
     * @param int           $batch_size        Batch size for pagination.
     * @param bool          $dry_run           Dry-run simulation flag.
     * @param callable|null $progress_callback Optional progress callback.
     *
     * @return Migration_Table_Result
     * @throws RandomException When value migration fails.
     */
    private function migrate_table_batches(
        wpdb $db,
        string $table,
        array $valid_columns,
        int $total_rows,
        int $batch_size,
        bool $dry_run,
        ?callable $progress_callback
    ): Migration_Table_Result {
        $last_id         = 0;
        $scanned_rows    = 0;
        $migrated_rows   = 0;
        $migrated_fields = 0;
        $errors          = [];
        $column_select   = implode( ', ', array_map( static fn( string $col ) => "`$col`", $valid_columns ) );

        while ( true ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $sql = $db->prepare(
                "SELECT `id`, $column_select FROM `$table` WHERE `id` > %d ORDER BY `id` LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $last_id,
                $batch_size
            );

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows = $db->get_results( $sql );
            try {
                $this->assert_read_succeeded( $db );
            } catch ( Migration_Read_Failed_Exception $e ) {
                $errors[] = sprintf( 'Table %s: query failed: %s', $table, $e->getMessage() );
                break;
            }
            if ( empty( $rows ) ) {
                break;
            }

            foreach ( $rows as $row ) {
                $last_id = (int) $row->id;
                ++$scanned_rows;

                $update_data = $this->migrate_row_values( $row, $table, $valid_columns, $errors );
                $this->apply_row_update(
                    $table,
                    (int) $row->id,
                    $update_data,
                    $dry_run,
                    $migrated_rows,
                    $migrated_fields,
                    $errors
                );
            }

            if ( null !== $progress_callback ) {
                $progress_callback( $table, $scanned_rows, $total_rows, $migrated_rows );
            }

            if ( count( $rows ) < $batch_size ) {
                break;
            }
        }

        return new Migration_Table_Result(
            table: $table,
            scanned_rows: $scanned_rows,
            migrated_rows: $migrated_rows,
            migrated_fields: $migrated_fields,
            errors: $errors
        );
    }

    /**
     * Migrates field values for a single row and collects any migration errors.
     *
     * @param stdClass $row           Database row object.
     * @param string   $table         Full table name.
     * @param string[] $valid_columns Valid columns to migrate.
     * @param string[] $errors        Accumulated error list by reference.
     * @return array<string, mixed> Column updates to apply.
     * @throws RandomException When value migration fails unexpectedly.
     */
    private function migrate_row_values( stdClass $row, string $table, array $valid_columns, array &$errors ): array {
        $update_data = [];
        foreach ( $valid_columns as $column ) {
            $raw = $row->$column ?? null;
            $res = $this->migrate_value( $raw );
            if ( null !== $res['error'] ) {
                $errors[] = sprintf( 'Table %s row ID %d column %s: %s', $table, $row->id, $column, $res['error'] );
            } elseif ( $res['migrated'] ) {
                $update_data[ $column ] = $res['value'];
            }
        }
        return $update_data;
    }

    /**
     * Applies updates to a row or simulates them during dry run.
     *
     * @param string               $table           Full table name.
     * @param int                  $row_id          Row ID.
     * @param array<string, mixed> $update_data     Updated column values.
     * @param bool                 $dry_run         Dry run flag.
     * @param int                  $migrated_rows   Migrated rows counter by reference.
     * @param int                  $migrated_fields Migrated fields counter by reference.
     * @param string[]             $errors          Errors list by reference.
     */
    private function apply_row_update(
        string $table,
        int $row_id,
        array $update_data,
        bool $dry_run,
        int &$migrated_rows,
        int &$migrated_fields,
        array &$errors
    ): void {
        if ( empty( $update_data ) ) {
            return;
        }

        if ( $dry_run ) {
            ++$migrated_rows;
            $migrated_fields += count( $update_data );
            return;
        }

        $db      = $this->require_wpdb();
        $updated = $db->update(
            $table,
            $update_data,
            [ 'id' => $row_id ]
        );
        if ( false === $updated ) {
            $errors[] = sprintf(
                'Table %s row ID %d update failed: %s',
                $table,
                $row_id,
                ! empty( $db->last_error ) ? $db->last_error : 'Database update returned false'
            );
        } else {
            ++$migrated_rows;
            $migrated_fields += count( $update_data );
        }
    }

    /**
     * Discovers which candidate columns exist in the table.
     *
     * @param wpdb     $db      WordPress database connection.
     * @param string   $table   Full table name.
     * @param string[] $columns Candidate columns.
     * @return string[] Existing columns.
     * @throws Migration_Read_Failed_Exception When a database read fails.
     */
    private function get_valid_columns( wpdb $db, string $table, array $columns ): array {
        $valid_columns = [];
        foreach ( $columns as $column ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $exists = $db->get_var( "SHOW COLUMNS FROM `$table` LIKE '$column'" );
            $this->assert_read_succeeded( $db );
            if ( ! empty( $exists ) ) {
                $valid_columns[] = $column;
            }
        }
        return $valid_columns;
    }

    /**
     * Throws when the previous raw read query failed (wpdb returns null/empty on failure).
     *
     * @param wpdb $db Database connection.
     * @throws Migration_Read_Failed_Exception When wpdb reports an error.
     */
    private function assert_read_succeeded( wpdb $db ): void {
        $error = $db->last_error;
        if ( '' !== $error ) {
            $db->last_error = '';
            throw new Migration_Read_Failed_Exception( $error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    /**
     * Validates table readiness for migration.
     *
     * @param wpdb     $db            WordPress database connection.
     * @param string   $table         Full table name.
     * @param string[] $valid_columns Discovered valid columns.
     * @return Migration_Table_Result|null Result if table should be skipped, null if ready.
     * @throws Migration_Read_Failed_Exception When a database read fails.
     */
    private function validate_table_readiness( wpdb $db, string $table, array $valid_columns ): ?Migration_Table_Result {
        if ( empty( $valid_columns ) ) {
            return new Migration_Table_Result( table: $table, skipped: true, message: 'No candidate columns found in table' );
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $has_id = (bool) $db->get_var( "SHOW COLUMNS FROM `$table` LIKE 'id'" );
        $this->assert_read_succeeded( $db );
        if ( ! $has_id ) {
            return new Migration_Table_Result( table: $table, skipped: true, message: "Table does not have an 'id' primary key column" );
        }

        return null;
    }

    /**
     * Converts a raw database column value from serialized PHP to JSON if needed.
     *
     * @param mixed $raw Raw value from database.
     *
     * @return array{migrated: bool, value: ?string, error: ?string}
     * @throws RandomException When the value cannot be migrated.
     */
    public function migrate_value( mixed $raw ): array {
        if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
            return [
                'migrated' => false,
                'value'    => null,
                'error'    => null,
            ];
        }

        $trimmed = trim( $raw );

        if ( self::is_json_string( $trimmed ) ) {
            return [
                'migrated' => false,
                'value'    => $trimmed,
                'error'    => null,
            ];
        }

        if ( ! self::is_serialized_string( $trimmed ) ) {
            $response = [
                'migrated' => false,
                'value'    => $raw,
                'error'    => null,
            ];
        } else {
            $response = $this->convert_serialized_to_json( $trimmed, $raw );
        }

        return $response;
    }

    /**
     * Converts a confirmed serialized PHP string payload into JSON or returns an error.
     *
     * @param string $trimmed Trimmed candidate serialized string.
     * @param string $raw Original raw string.
     *
     * @return array{migrated: bool, value: string, error: ?string}
     * @throws RandomException When the serialized string is not supported.
     */
    private function convert_serialized_to_json( string $trimmed, string $raw ): array {
        if ( str_starts_with( $trimmed, 'C:' ) || str_starts_with( $trimmed, 'E:' ) ) {
            return [
                'migrated' => false,
                'value'    => $raw,
                'error'    => 'Unsupported serialized format: ' . substr( $trimmed, 0, 2 ),
            ];
        }

        $decoded = self::unserialize_safe( $trimmed );

        if ( false === $decoded && 'b:0;' !== $trimmed && 'b:0' !== rtrim( $trimmed, ';' ) ) {
            return [
                'migrated' => false,
                'value'    => $raw,
                'error'    => 'Failed to unserialize PHP payload',
            ];
        }

        try {
            $normalized = self::normalize_decoded_data( $decoded );
            $json       = function_exists( 'wp_json_encode' ) ? wp_json_encode( $normalized ) : json_encode( $normalized ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode

            if ( false !== $json ) {
                $response = [
                    'migrated' => true,
                    'value'    => $json,
                    'error'    => null,
                ];
            }

            $error = 'Failed to JSON encode unserialized payload: ' . json_last_error_msg();
        } catch ( RuntimeException $e ) {
            $error = $e->getMessage();
        }

        if ( empty( $response ) ) {
            $response = [
                'migrated' => false,
                'value'    => $raw,
                'error'    => $error,
            ];
        }
        return $response;
    }

    /**
     * Checks if a string is a valid JSON array, object, or literal.
     *
     * @param string $data String to test.
     * @return bool True if valid JSON string.
     */
    public static function is_json_string( string $data ): bool {
        if ( 'null' === $data || 'true' === $data || 'false' === $data ) {
            return true;
        }
        $first = $data[0] ?? '';
        $last  = substr( $data, -1 );
        if ( ( '{' === $first && '}' === $last ) || ( '[' === $first && ']' === $last ) || ( '"' === $first && '"' === $last ) ) {
            return json_validate( $data );
        }
        return false;
    }

    /**
     * Checks if a string appears to be serialized PHP data.
     *
     * @param string $data Candidate string.
     * @return bool
     */
    public static function is_serialized_string( string $data ): bool {
        if ( 'N;' === $data ) {
            return true;
        }

        if ( strlen( $data ) < 4 || ':' !== $data[1] || ! in_array( substr( $data, -1 ), [ ';', '}' ], true ) ) {
            return false;
        }

        $token = $data[0];

        return match ( $token ) {
            's'             => '"' === substr( $data, -2, 1 ) && preg_match( '/^s:\d+:/', $data ),
            'a', 'O', 'E', 'C' => (bool) preg_match( "/^$token:[0-9]+:/s", $data ),
            'b', 'i', 'd'      => (bool) preg_match( "/^$token:[0-9.E+-]+;$/", $data ),
            default         => false,
        };
    }
    /**
     * Unserializes legacy PHP serialized data safely without arbitrary class instantiation.
     *
     * In case of broken byte lengths (e.g. from emoji or charset conversions), attempts length repair.
     *
     * @param string $data Serialized data.
     * @return mixed Unserialized data or false on failure.
     */
    public static function unserialize_safe( string $data ): mixed {
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- Safe allowlisted deserialization strictly for database migration to JSON without arbitrary object instantiation.
        $res = @unserialize( $data, [ 'allowed_classes' => [ stdClass::class ] ] );
        if ( false !== $res || 'b:0;' === $data || 'b:0' === rtrim( $data, ';' ) ) {
            return $res;
        }

        // Attempt repair for malformed serialized strings with string length mismatches (e.g. UTF-8 multibyte or replaced emojis).
        $repaired = self::repair_serialized_string_lengths( $data );
        if ( $repaired !== $data ) {
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- Safe allowlisted deserialization strictly for database migration to JSON without arbitrary object instantiation.
            return @unserialize( $repaired, [ 'allowed_classes' => [ stdClass::class ] ] );
        }

        return false;
    }

    /**
     * Repairs string length descriptors in serialized PHP strings (s:N:"";).
     *
     * @param string $data Serialized string with potentially mismatched byte lengths.
     * @return string Repaired serialized string.
     */
    public static function repair_serialized_string_lengths( string $data ): string {
        $result = preg_replace_callback(
            '/s:(\d+):"(.*?)";(?=[OENsbida]:|}|$)/s',
            static function ( array $matches ): string {
                return 's:' . strlen( $matches[2] ) . ':"' . $matches[2] . '";';
            },
            $data
        );

        return is_string( $result ) ? $result : $data;
    }

    /**
     * Maximum recursion depth permitted during decoded data normalisation.
     */
    public const int MAX_NORMALIZATION_DEPTH = 128;

    /**
     * Recursively normalises decoded data into clean nested arrays/scalars.
     *
     * Strips PHP private/protected property null byte prefixes (\x00Class\x00 and \x00*\x00),
     * and removes __PHP_Incomplete_Class_Name markers.
     *
     * Enforces cycle detection (for self-referential objects and arrays), depth limits,
     * and property name collision detection.
     *
     * @param mixed                 $data            Unserialized data.
     * @param SplObjectStorage|null $visited_objects Visited objects set for cycle detection.
     * @param int                   $depth           Current recursion depth.
     * @param string|null           $guard_key       Per-call random key for array cycle detection.
     * @param stdClass|null         $guard_marker    Per-call unique marker object for array cycle detection.
     *
     * @return mixed Clean normalized data.
     * @throws Plugin_Exception | RandomException When cycle, depth limit, guard key collision, or property name collision is detected.
     */
    public static function normalize_decoded_data(
        mixed &$data,
        ?SplObjectStorage $visited_objects = null,
        int $depth = 0,
        ?string $guard_key = null,
        ?stdClass $guard_marker = null
    ): mixed {
        if ( $depth > self::MAX_NORMALIZATION_DEPTH ) {
            throw new Plugin_Exception( 'Maximum recursion depth exceeded during normalization' );
        }

        $visited_objects ??= new SplObjectStorage();

        if ( null === $guard_key || null === $guard_marker ) {
            $guard_key    = '__rm_cycle_guard_' . bin2hex( random_bytes( 16 ) ) . '__';
            $guard_marker = new stdClass();
        }

        if ( is_object( $data ) ) {
            return self::normalize_object( $data, $visited_objects, $depth, $guard_key, $guard_marker );
        }

        if ( is_array( $data ) ) {
            return self::normalize_array( $data, $visited_objects, $depth, $guard_key, $guard_marker );
        }

        return $data;
    }

    /**
     * Normalises an object into an associative array after stripping null-byte prefixes and detecting cycles.
     *
     * @param object           $data            Object to normalize.
     * @param SplObjectStorage $visited_objects Visited objects set for cycle detection.
     * @param int              $depth           Current recursion depth.
     * @param string           $guard_key       Per-call random key for array cycle detection.
     * @param stdClass         $guard_marker    Per-call unique marker object for array cycle detection.
     *
     * @return array<string|int, mixed> Clean normalized array representation of object properties.
     * @throws Plugin_Exception | RandomException When recursion or collision detected.
     */
    private static function normalize_object(
        object $data,
        SplObjectStorage $visited_objects,
        int $depth,
        string $guard_key,
        stdClass $guard_marker
    ): array {
        if ( $visited_objects->contains( $data ) ) {
            throw new Plugin_Exception( 'Recursive object reference detected' );
        }

        $visited_objects->attach( $data );
        $props = (array) $data;
        unset( $props['__PHP_Incomplete_Class_Name'] );

        $normalized = [];
        try {
            foreach ( $props as $key => $val ) {
                $clean_key = self::clean_property_key( $key );
                if ( array_key_exists( $clean_key, $normalized ) ) {
                    throw new Plugin_Exception( 'Property name collision detected for key: ' . $clean_key );
                }
                $normalized[ $clean_key ] = self::normalize_decoded_data( $val, $visited_objects, $depth + 1, $guard_key, $guard_marker );
            }
        } finally {
            $visited_objects->detach( $data );
        }

        return $normalized;
    }

    /**
     * Normalises an array after detecting reference cycles and property collisions.
     *
     * @param array            $data            Array to normalize (passed by reference).
     * @param SplObjectStorage $visited_objects Visited objects set for cycle detection.
     * @param int              $depth           Current recursion depth.
     * @param string           $guard_key       Per-call random key for array cycle detection.
     * @param stdClass         $guard_marker    Per-call unique marker object for array cycle detection.
     *
     * @return array<string|int, mixed> Clean normalized array.
     * @throws Plugin_Exception | RandomException When recursion or collision detected.
     */
    private static function normalize_array(
        array &$data,
        SplObjectStorage $visited_objects,
        int $depth,
        string $guard_key,
        stdClass $guard_marker
    ): array {
        if ( array_key_exists( $guard_key, $data ) ) {
            if ( $data[ $guard_key ] === $guard_marker ) {
                throw new Plugin_Exception( 'Recursive array reference detected' );
            }
            throw new Plugin_Exception( esc_html( 'Guard key collision detected for key: ' . $guard_key ) );
        }

        $data[ $guard_key ] = $guard_marker;
        $normalized         = [];
        try {
            foreach ( $data as $key => &$val ) {
                if ( $guard_key === $key ) {
                    continue;
                }
                $clean_key = self::clean_property_key( $key );
                if ( array_key_exists( $clean_key, $normalized ) ) {
                    throw new Plugin_Exception( esc_html( 'Property name collision detected for key: ' . $clean_key ) );
                }
                $normalized[ $clean_key ] = self::normalize_decoded_data( $val, $visited_objects, $depth + 1, $guard_key, $guard_marker );
            }
        } finally {
            unset( $data[ $guard_key ] );
        }

        return $normalized;
    }

    /**
     * Strips PHP private/protected property null byte prefixes (\x00Class\x00 and \x00*\x00).
     *
     * @param string|int $key Property or array key.
     * @return string|int Cleaned key.
     */
    private static function clean_property_key( string|int $key ): string|int {
        return is_string( $key ) ? (string) preg_replace( '/^\x00[^\x00]*+\x00/', '', $key ) : $key;
    }

    /**
     * Requires and returns the database connection.
     *
     * @return wpdb
     */
    private function require_wpdb(): wpdb {
        return $this->wpdb;
    }
}
