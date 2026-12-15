<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration;

use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;
use wpdb;

/**
 * Database access for migrations: every call throws on a database error.
 *
 * Note that wpdb resets last_error on every query, so errors must be checked per call.
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final readonly class Checked_Database {
    /**
     * @param wpdb $wpdb Database connection.
     */
    public function __construct( private wpdb $wpdb ) {
    }

    /**
     * Raw connection for properties (prefix, charset) and collaborators; do not run queries on it.
     *
     * @return wpdb
     */
    public function connection(): wpdb {
        return $this->wpdb;
    }

    /**
     * Prepare a query.
     *
     * @param string $query Query.
     * @param mixed  ...$args Arguments.
     *
     * @return string
     */
    public function prepare( string $query, mixed ...$args ): string {
        return (string) $this->wpdb->prepare( $query, ...$args ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }

    /**
     * Run a query.
     *
     * @param string $sql SQL.
     *
     * @return int|bool
     */
    public function query( string $sql ): int|bool {
        $result = $this->wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
        $this->check();
        return $result ?? false;
    }

    /**
     * Fetch rows.
     *
     * @param string $sql    SQL.
     * @param string $output Output type.
     *
     * @return array
     */
    public function get_results( string $sql, string $output = OBJECT ): array {
        $result = $this->wpdb->get_results( $sql, $output ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
        $this->check();
        return is_array( $result ) ? $result : array();
    }

    /**
     * Fetch one column.
     *
     * @param string $sql SQL.
     *
     * @return array
     */
    public function get_col( string $sql ): array {
        $result = $this->wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
        $this->check();
        return $result;
    }

    /**
     * Fetch a single value.
     *
     * @param string $sql SQL.
     *
     * @return string|null
     */
    public function get_var( string $sql ): ?string {
        $result = $this->wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
        $this->check();
        return $result;
    }

    /**
     * Fetch a single row.
     *
     * @param string $sql    SQL.
     * @param string $output Output type.
     *
     * @return array|object|null
     */
    public function get_row( string $sql, string $output = OBJECT ): array|object|null {
        $result = $this->wpdb->get_row( $sql, $output ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
        $this->check();
        return $result;
    }

    /**
     * Update rows.
     *
     * @param string     $table Table.
     * @param array      $data  Data.
     * @param array      $where Where.
     * @param array|null $format Data formats.
     * @param array|null $where_format Where formats.
     *
     * @return int|bool
     */
    public function update( string $table, array $data, array $where, ?array $format = null, ?array $where_format = null ): int|bool {
        $result = $this->wpdb->update( $table, $data, $where, $format, $where_format ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $this->check();
        return $result ?? false;
    }

    /**
     * Insert a row.
     *
     * @param string $table Table.
     * @param array  $data  Data.
     *
     * @return int|bool
     */
    public function insert( string $table, array $data ): int|bool {
        $result = $this->wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $this->check();
        return $result ?? false;
    }

    /**
     * Delete rows.
     *
     * @param string $table Table.
     * @param array  $where Where.
     *
     * @return int|bool
     */
    public function delete( string $table, array $where ): int|bool {
        $result = $this->wpdb->delete( $table, $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $this->check();
        return $result ?? false;
    }

    /**
     * Throw when the last statement failed.
     *
     * @return void
     * @throws Plugin_Exception On database error.
     */
    private function check(): void {
        $error = $this->wpdb->last_error;
        if ( '' !== $error ) {
            $query   = $this->wpdb->last_query;
            $message = $error;
            if ( '' !== trim( $query ) && ! str_contains( $error, $query ) ) {
                $message .= sprintf( ' [query: %s]', $query );
            }
            $this->wpdb->last_error = '';
            throw new Plugin_Exception( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }
}
