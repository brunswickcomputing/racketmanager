<?php
declare( strict_types=1 );

/**
 * Transaction manager port.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Ports;

/**
 * Runs work inside a database transaction.
 */
interface Transaction_Manager_Interface {
    /**
     * Run work atomically: commit on success, roll back and rethrow on failure. Nested runs join the outer transaction.
     *
     * @param callable $work Work to run.
     *
     * @return mixed Result of the work.
     */
    public function run( callable $work ): mixed;
}
