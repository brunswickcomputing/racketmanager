<?php
declare( strict_types=1 );
/**
 * Wpdb_Transactions trait
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Repositories
 */

namespace Racketmanager\Repositories\Concerns;

use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;

/**
 * Shared transaction helpers for repositories holding a `$this->wpdb` connection.
 *
 * Each helper is a no-op when no connection is available so composite
 * operations degrade gracefully in tests that construct repositories without one.
 */
trait Wpdb_Transactions {
    /**
     * Start a database transaction.
     *
     * @return void
     */
    protected function begin_transaction(): void {
        $state = $this->transaction_state();
        if ( $state?->is_outer_active() ) {
            $this->run_savepoint_statement( $state, 'SAVEPOINT ' . $state->push_savepoint() );
            return;
        }
        $this->run_transaction_statement( 'START TRANSACTION' );
    }

    /**
     * Commit the current database transaction.
     *
     * @return void
     */
    protected function commit(): void {
        $state = $this->transaction_state();
        if ( $state?->is_outer_active() ) {
            $name = $state->peek_savepoint();
            if ( null !== $name ) {
                $this->run_savepoint_statement( $state, 'RELEASE SAVEPOINT ' . $name );
                $state->pop_savepoint();
            }
            return;
        }
        $this->run_transaction_statement( 'COMMIT' );
    }

    /**
     * Roll back the current database transaction.
     *
     * @return void
     */
    protected function rollback(): void {
        $state = $this->transaction_state();
        if ( $state?->is_outer_active() ) {
            $name = $state->peek_savepoint();
            if ( null !== $name ) {
                $this->run_savepoint_statement( $state, 'ROLLBACK TO SAVEPOINT ' . $name );
                $state->pop_savepoint();
            }
            return;
        }
        $this->run_transaction_statement( 'ROLLBACK' );
    }

    /**
     * Transaction state for this connection.
     *
     * @return Transaction_State|null
     */
    private function transaction_state(): ?Transaction_State {
        // @phpstan-ignore booleanAnd.rightAlwaysTrue
        if ( isset( $this->wpdb ) ) {
            return Transaction_State::for_connection( $this->wpdb );
        }
        return null;
    }

    /**
     * Run a savepoint statement, failing closed.
     *
     * @param Transaction_State $state     Connection state.
     * @param string            $statement Savepoint statement.
     *
     * @return void
     * @throws Plugin_Exception When the statement fails; the outer transaction becomes rollback-only.
     */
    private function run_savepoint_statement( Transaction_State $state, string $statement ): void {
        if ( false === $this->wpdb->query( $statement ) ) {
            $state->mark_rollback_only();
            throw new Plugin_Exception( esc_html( 'Savepoint statement failed: ' . $statement ) );
        }
    }

    /**
     * Issue a transaction control statement when a connection is available.
     *
     * @param string $statement SQL transaction control statement (START TRANSACTION, COMMIT or ROLLBACK).
     *
     * @return void
     */
    private function run_transaction_statement( string $statement ): void {
        // @phpstan-ignore booleanAnd.rightAlwaysTrue
        if ( isset( $this->wpdb ) ) {
            $this->wpdb->query( $statement );
        }
    }
}
