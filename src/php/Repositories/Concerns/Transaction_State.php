<?php
declare( strict_types=1 );
/**
 * Transaction_State class
 *
 * @package RacketManager
 * @subpackage Repositories
 */

namespace Racketmanager\Repositories\Concerns;

use WeakMap;
use wpdb;

/**
 * Per-connection record of whether an outer transaction is open.
 *
 * While the Application transaction manager holds a transaction, repository
 * units of work use savepoints so their COMMIT cannot end the outer transaction.
 * State is keyed by wpdb instance, so separate connections never interfere.
 */
final class Transaction_State {
    /**
     * State per connection.
     *
     * @var WeakMap<wpdb, Transaction_State>|null
     */
    private static ?WeakMap $states = null;

    /**
     * Outer transaction depth.
     *
     * @var int
     */
    private int $outer_depth = 0;

    /**
     * Savepoint counter.
     *
     * @var int
     */
    private int $savepoints = 0;

    /**
     * Whether the outer transaction must roll back.
     *
     * @var bool
     */
    private bool $rollback_only = false;

    /**
     * Stack of open savepoint names.
     *
     * @var array<int, string>
     */
    private array $stack = array();

    /**
     * Get the state for a connection.
     *
     * @param wpdb $wpdb Connection.
     *
     * @return Transaction_State
     */
    public static function for_connection( wpdb $wpdb ): Transaction_State {
        self::$states ??= new WeakMap();
        if ( ! isset( self::$states[ $wpdb ] ) ) {
            self::$states[ $wpdb ] = new self();
        }
        return self::$states[ $wpdb ];
    }

    /**
     * Mark an outer transaction as started.
     *
     * @return void
     */
    public function enter_outer(): void {
        if ( 0 === $this->outer_depth ) {
            $this->rollback_only = false;
            $this->stack         = array();
        }
        ++$this->outer_depth;
    }

    /**
     * Mark an outer transaction as finished.
     *
     * @return void
     */
    public function leave_outer(): void {
        $this->outer_depth = max( 0, $this->outer_depth - 1 );
        if ( 0 === $this->outer_depth ) {
            $this->stack         = array();
            $this->rollback_only = false;
        }
    }

    /**
     * Whether an outer transaction is open.
     *
     * @return bool
     */
    public function is_outer_active(): bool {
        return $this->outer_depth > 0;
    }

    /**
     * Mark the outer transaction as rollback-only.
     *
     * @return void
     */
    public function mark_rollback_only(): void {
        if ( $this->outer_depth > 0 ) {
            $this->rollback_only = true;
        }
    }

    /**
     * Whether the outer transaction must roll back.
     *
     * @return bool
     */
    public function is_rollback_only(): bool {
        return $this->rollback_only;
    }

    /**
     * Create the next savepoint name and push it.
     *
     * @return string
     */
    public function push_savepoint(): string {
        $name          = 'rm_sp_' . ( ++$this->savepoints );
        $this->stack[] = $name;
        return $name;
    }

    /**
     * Peek at the most recent savepoint name without removing it.
     *
     * @return string|null
     */
    public function peek_savepoint(): ?string {
        return $this->stack ? $this->stack[ array_key_last( $this->stack ) ] : null;
    }

    /**
     * Pop the most recent savepoint name.
     *
     * @return string|null
     */
    public function pop_savepoint(): ?string {
        return array_pop( $this->stack );
    }
}
