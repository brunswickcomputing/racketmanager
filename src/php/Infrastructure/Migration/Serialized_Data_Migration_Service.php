<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration;

use InvalidArgumentException;
use LogicException;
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
     * @var wpdb|null
     */
    private ?wpdb $wpdb;

    /**
     * Serialized_Data_Migration_Service constructor.
     *
     * @param wpdb|null $wpdb Optional WordPress database object.
     */
    public function __construct( ?wpdb $wpdb = null ) {
        $this->wpdb = $wpdb ?? ( $GLOBALS['wpdb'] ?? null );
    }

    /**
     * Resolves the full table name for a table configuration definition.
     *
     * @param string                                                 $key Table key.
     * @param array{suffix: string, columns: string[], property?: string} $def Table definition.
     * @return string Full database table name.
     */
    public function resolve_table_name( string $key, array $def ): string {
        $db = $this->require_wpdb();
        if ( isset( $def['property'] ) && ! empty( $db->{$def['property']} ) ) {
            return (string) $db->{$def['property']};
        }
        $prefix = isset( $db->prefix ) ? (string) $db->prefix : 'wp_';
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
        $prefix         = strtolower( isset( $db->prefix ) ? (string) $db->prefix : 'wp_' );
        $without_prefix = str_starts_with( $trimmed, $prefix ) ? substr( $trimmed, strlen( $prefix ) ) : $trimmed;

        foreach ( self::TARGET_TABLES as $key => $def ) {
            $table_name = $this->resolve_table_name( $key, $def );
            $full_name  = strtolower( $table_name );
            if (
                $trimmed === strtolower( $key )
                || $trimmed === strtolower( $def['suffix'] )
                || $trimmed === $full_name
                || $without_prefix === strtolower( $def['suffix'] )
                || ( isset( $def['property'] ) && $trimmed === strtolower( $def['property'] ) )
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
     * @throws InvalidArgumentException When the table filter specifies an unknown table.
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
                throw new InvalidArgumentException( sprintf( 'Unknown target table: %s', $table_filter ) );
            }
            $tables_to_migrate[ $matched['key'] ] = [
                'table_name' => $matched['table_name'],
                'columns'    => $matched['columns'],
            ];
        } else {
            foreach ( self::TARGET_TABLES as $key => $def ) {
                $tables_to_migrate[ $key ] = [
                    'table_name' => $this->resolve_table_name( $key, $def ),
                    'columns'    => $def['columns'],
                ];
            }
        }

        $total_scanned         = 0;
        $total_migrated_rows   = 0;
        $total_migrated_fields = 0;
        $all_errors            = [];
        $table_results         = [];

        foreach ( $tables_to_migrate as $key => $target ) {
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
     * @param string        $table             Full table name.
     * @param string[]      $columns           Candidate columns.
     * @param int           $batch_size        Batch size for pagination.
     * @param bool          $dry_run           Whether to simulate without saving.
     * @param callable|null $progress_callback Optional progress callback.
     * @return Migration_Table_Result
     */
    public function migrate_table(
        string $table,
        array $columns,
        int $batch_size = 100,
        bool $dry_run = false,
        ?callable $progress_callback = null
    ): Migration_Table_Result {
        $db = $this->require_wpdb();

        // 1. Check table existence.
        $table_exists = $db->get_var( $db->prepare( 'SHOW TABLES LIKE %s', $table ) );
        if ( ! $table_exists ) {
            return new Migration_Table_Result(
                table: $table,
                skipped: true,
                message: 'Table does not exist'
            );
        }

        // 2. Discover existing target columns in table.
        $valid_columns = [];
        foreach ( $columns as $column ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $exists = $db->get_var( "SHOW COLUMNS FROM `$table` LIKE '$column'" );
            if ( ! empty( $exists ) ) {
                $valid_columns[] = $column;
            }
        }

        if ( empty( $valid_columns ) ) {
            return new Migration_Table_Result(
                table: $table,
                skipped: true,
                message: 'No candidate columns found in table'
            );
        }

        // 3. Check for 'id' primary key column.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $has_id = (bool) $db->get_var( "SHOW COLUMNS FROM `$table` LIKE 'id'" );
        if ( ! $has_id ) {
            return new Migration_Table_Result(
                table: $table,
                skipped: true,
                message: "Table does not have an 'id' primary key column"
            );
        }

        // 4. Count total rows.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
        $total_rows = (int) $db->get_var( "SELECT COUNT(*) FROM `$table`" );
        if ( 0 === $total_rows ) {
            return new Migration_Table_Result(
                table: $table,
                scanned_rows: 0,
                migrated_rows: 0,
                migrated_fields: 0,
                message: 'Table is empty'
            );
        }

        $last_id         = 0;
        $scanned_rows    = 0;
        $migrated_rows   = 0;
        $migrated_fields = 0;
        $errors          = [];
        $column_select   = implode( ', ', array_map( static fn( string $col ) => "`$col`", $valid_columns ) );

        while ( true ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $sql = $db->prepare(
                "SELECT `id`, $column_select FROM `$table` WHERE `id` > %d ORDER BY `id` ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $last_id,
                $batch_size
            );

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows = $db->get_results( $sql );
            if ( empty( $rows ) ) {
                break;
            }

            foreach ( $rows as $row ) {
                $last_id = (int) $row->id;
                $scanned_rows++;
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

                if ( ! empty( $update_data ) ) {
                    if ( $dry_run ) {
                        $migrated_rows++;
                        $migrated_fields += count( $update_data );
                    } else {
                        $updated = $db->update(
                            $table,
                            $update_data,
                            [ 'id' => $row->id ]
                        );
                        if ( false === $updated ) {
                            $errors[] = sprintf(
                                'Table %s row ID %d update failed: %s',
                                $table,
                                $row->id,
                                ! empty( $db->last_error ) ? $db->last_error : 'Database update returned false'
                            );
                        } else {
                            $migrated_rows++;
                            $migrated_fields += count( $update_data );
                        }
                    }
                }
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
     * Converts a raw database column value from serialized PHP to JSON if needed.
     *
     * @param mixed $raw Raw value from database.
     * @return array{migrated: bool, value: ?string, error: ?string}
     */
    public function migrate_value( mixed $raw ): array {
        if ( null === $raw || '' === $raw ) {
            return [ 'migrated' => false, 'value' => null, 'error' => null ];
        }

        if ( ! is_string( $raw ) ) {
            return [ 'migrated' => false, 'value' => null, 'error' => null ];
        }

        $trimmed = trim( $raw );
        if ( '' === $trimmed ) {
            return [ 'migrated' => false, 'value' => null, 'error' => null ];
        }

        // If already valid JSON, do nothing.
        if ( self::is_json_string( $trimmed ) ) {
            return [ 'migrated' => false, 'value' => $trimmed, 'error' => null ];
        }

        // If not serialized PHP, do nothing (e.g. plain scalar text).
        if ( ! self::is_serialized_string( $trimmed ) ) {
            return [ 'migrated' => false, 'value' => $raw, 'error' => null ];
        }

        // Detect unsupported serialization formats (C: for custom Serializable, E: for PHP Enums).
        if ( str_starts_with( $trimmed, 'C:' ) || str_starts_with( $trimmed, 'E:' ) ) {
            return [
                'migrated' => false,
                'value'    => $raw,
                'error'    => 'Unsupported serialized format: ' . substr( $trimmed, 0, 2 ),
            ];
        }

        // Safe unserialize without arbitrary object instantiation.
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
        } catch ( RuntimeException $e ) {
            return [
                'migrated' => false,
                'value'    => $raw,
                'error'    => $e->getMessage(),
            ];
        }

        $json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $normalized ) : json_encode( $normalized );
        if ( false === $json ) {
            return [
                'migrated' => false,
                'value'    => $raw,
                'error'    => 'Failed to JSON encode unserialized payload: ' . json_last_error_msg(),
            ];
        }

        return [
            'migrated' => true,
            'value'    => $json,
            'error'    => null,
        ];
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
            json_decode( $data, true );
            return JSON_ERROR_NONE === json_last_error();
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
        if ( strlen( $data ) < 4 || ':' !== $data[1] ) {
            return false;
        }
        $last_char = substr( $data, -1 );
        if ( ';' !== $last_char && '}' !== $last_char ) {
            return false;
        }
        $token = $data[0];
        switch ( $token ) {
            case 's':
                if ( '"' !== substr( $data, -2, 1 ) ) {
                    return false;
                }
                // Fall through.
            case 'a':
            case 'O':
            case 'E':
            case 'C':
                return (bool) preg_match( "/^$token:[0-9]+:/s", $data );
            case 'b':
            case 'i':
            case 'd':
                return (bool) preg_match( "/^$token:[0-9.E+-]+;$/", $data );
            default:
                return false;
        }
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
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Safe allowlisted deserialization strictly for database migration to JSON without arbitrary object instantiation.
        $res = @unserialize( $data, [ 'allowed_classes' => [ stdClass::class ] ] );
        if ( false !== $res || 'b:0;' === $data || 'b:0' === rtrim( $data, ';' ) ) {
            return $res;
        }

        // Attempt repair for malformed serialized strings with string length mismatches (e.g. UTF-8 multi-byte or replaced emojis).
        $repaired = self::repair_serialized_string_lengths( $data );
        if ( $repaired !== $data ) {
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Safe allowlisted deserialization strictly for database migration to JSON without arbitrary object instantiation.
            return @unserialize( $repaired, [ 'allowed_classes' => [ stdClass::class ] ] );
        }

        return false;
    }

    /**
     * Repairs string length descriptors in serialized PHP strings (s:N:"...";).
     *
     * @param string $data Serialized string with potentially mismatched byte lengths.
     * @return string Repaired serialized string.
     */
    public static function repair_serialized_string_lengths( string $data ): string {
        $result = preg_replace_callback(
            '/s:(\d+):"(.*?)";(?=[a-zOENsbida]:|}|$)/s',
            static function ( array $matches ): string {
                return 's:' . strlen( $matches[2] ) . ':"' . $matches[2] . '";';
            },
            $data
        );

        return is_string( $result ) ? $result : $data;
    }

    /**
     * Recursively normalizes decoded data into clean nested arrays/scalars.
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
     * @return mixed Clean normalized data.
     * @throws RuntimeException When cycle, depth limit, guard key collision, or property name collision is detected.
     */
    public static function normalize_decoded_data(
        mixed &$data,
        ?SplObjectStorage $visited_objects = null,
        int $depth = 0,
        ?string $guard_key = null,
        ?stdClass $guard_marker = null
    ): mixed {
        if ( $depth > 128 ) {
            throw new RuntimeException( 'Maximum recursion depth exceeded during normalization' );
        }

        if ( null === $visited_objects ) {
            $visited_objects = new SplObjectStorage();
        }

        if ( null === $guard_key || null === $guard_marker ) {
            $guard_key    = '__rm_cycle_guard_' . bin2hex( random_bytes( 16 ) ) . '__';
            $guard_marker = new stdClass();
        }

        if ( is_object( $data ) ) {
            if ( $visited_objects->contains( $data ) ) {
                throw new RuntimeException( 'Recursive object reference detected' );
            }
            $visited_objects->attach( $data );

            $props = (array) $data;
            unset( $props['__PHP_Incomplete_Class_Name'] );
            $normalized = [];
            try {
                foreach ( $props as $key => $val ) {
                    $clean_key = is_string( $key ) ? (string) preg_replace( '/^\x00.*?\x00/', '', $key ) : $key;
                    if ( array_key_exists( $clean_key, $normalized ) ) {
                        throw new RuntimeException( 'Property name collision detected for key: ' . $clean_key );
                    }
                    $normalized[ $clean_key ] = self::normalize_decoded_data( $val, $visited_objects, $depth + 1, $guard_key, $guard_marker );
                }
            } finally {
                $visited_objects->detach( $data );
            }

            return $normalized;
        }

        if ( is_array( $data ) ) {
            if ( array_key_exists( $guard_key, $data ) ) {
                if ( $data[ $guard_key ] === $guard_marker ) {
                    throw new RuntimeException( 'Recursive array reference detected' );
                }
                throw new RuntimeException( 'Guard key collision detected for key: ' . $guard_key );
            }

            $data[ $guard_key ] = $guard_marker;
            $normalized         = [];
            try {
                foreach ( $data as $key => &$val ) {
                    if ( $guard_key === $key ) {
                        continue;
                    }
                    $clean_key = is_string( $key ) ? (string) preg_replace( '/^\x00.*?\x00/', '', $key ) : $key;
                    if ( array_key_exists( $clean_key, $normalized ) ) {
                        throw new RuntimeException( 'Property name collision detected for key: ' . $clean_key );
                    }
                    $normalized[ $clean_key ] = self::normalize_decoded_data( $val, $visited_objects, $depth + 1, $guard_key, $guard_marker );
                }
            } finally {
                unset( $data[ $guard_key ] );
            }

            return $normalized;
        }

        return $data;
    }

    /**
     * Requires and returns the database connection.
     *
     * @return wpdb
     * @throws LogicException When wpdb is not configured.
     */
    private function require_wpdb(): wpdb {
        if ( null === $this->wpdb ) {
            throw new LogicException( 'Serialized_Data_Migration_Service requires an active database connection.' );
        }
        return $this->wpdb;
    }
}
