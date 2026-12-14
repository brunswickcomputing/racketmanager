<?php
declare( strict_types=1 );

/**
 * Transaction manager over wpdb.
 *
 * @package RacketManager
 * @subpackage Infrastructure
 */

namespace Racketmanager\Infrastructure\Wordpress;

use Racketmanager\Application\Ports\Transaction_Manager_Interface;
use Racketmanager\Repositories\Concerns\Transaction_State;
use Throwable;
use wpdb;

/**
 * Transactions over wpdb with nesting via a depth counter.
 */
final class Wpdb_Transaction_Manager implements Transaction_Manager_Interface {
    /**
     * Current nesting depth.
     *
     * @var int
     */
    private int $depth = 0;

    /**
     * Set when a nested run failed, so the outermost run must roll back.
     *
     * @var bool
     */
    private bool $rollback_only = false;

    /**
     * Constructor.
     *
     * @param wpdb $wpdb WordPress database.
     */
    public function __construct( private readonly wpdb $wpdb ) {}

    /**
     * Per-connection transaction state.
     *
     * @return Transaction_State
     */
    private function state(): Transaction_State {
        return Transaction_State::for_connection( $this->wpdb );
    }

    /**
     * Run work atomically.
     *
     * @param callable $work Work to run.
     *
     * @return mixed
     * @throws Throwable Rethrown after rollback.
     * @throws Transaction_Exception When the transaction cannot start or commit.
     */
    public function run( callable $work ): mixed {
        if ( 0 === $this->depth && $this->state()->is_outer_active() ) {
            return $this->join_outer( $work );
        }
        if ( 0 === $this->depth ) {
            if ( false === $this->wpdb->query( 'START TRANSACTION' ) ) {
                throw new Transaction_Exception( esc_html( 'Could not start transaction: ' . $this->wpdb->last_error ) );
            }
            $this->rollback_only = false;
            $this->state()->enter_outer();
        }
        ++$this->depth;
        try {
            $result = $work();
        } catch ( Throwable $e ) {
            --$this->depth;
            $this->rollback_only = true;
            if ( 0 === $this->depth ) {
                $this->rollback_only = false;
                $this->wpdb->query( 'ROLLBACK' );
                $this->state()->leave_outer();
            }
            throw $e;
        }
        --$this->depth;
        if ( 0 === $this->depth ) {
            $state  = $this->state();
            $failed = $this->rollback_only || $state->is_rollback_only();
            $state->leave_outer();
            if ( $failed ) {
                $this->rollback_only = false;
                $this->wpdb->query( 'ROLLBACK' );
                throw new Transaction_Exception( 'Transaction rolled back because a nested unit of work failed.' );
            }
            if ( false === $this->wpdb->query( 'COMMIT' ) ) {
                $error = $this->wpdb->last_error;
                $this->wpdb->query( 'ROLLBACK' );
                throw new Transaction_Exception( esc_html( 'Could not commit transaction: ' . $error ) );
            }
        }
        return $result;
    }

    /**
     * Join an outer transaction opened by another manager on the same connection.
     *
     * @param callable $work Work to run.
     *
     * @return mixed
     * @throws Throwable Rethrown after marking the outer transaction rollback-only.
     */
    private function join_outer( callable $work ): mixed {
        try {
            return $work();
        } catch ( Throwable $e ) {
            $this->state()->mark_rollback_only();
            throw $e;
        }
    }
}
