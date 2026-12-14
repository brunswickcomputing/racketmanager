<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Support;

use Racketmanager\Application\Ports\Transaction_Manager_Interface;

/**
 * Test double that runs work without a database transaction.
 */
final class Passthrough_Transaction_Manager implements Transaction_Manager_Interface {
    /**
     * Run work directly.
     *
     * @param callable $work Work to run.
     *
     * @return mixed
     */
    public function run( callable $work ): mixed {
        return $work();
    }
}
