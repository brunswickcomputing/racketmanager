<?php
declare( strict_types=1 );
/**
 * Database upgrade runner adapter.
 *
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Admin
 */

namespace Racketmanager\Infrastructure\Wordpress\Admin;

use Racketmanager\Application\Admin\DTO\Database_Upgrade_Result;
use Racketmanager\Application\Admin\Exceptions\Database_Upgrade_Failed_Exception;
use Racketmanager\Application\Admin\Ports\Database_Upgrade_Runner_Interface;
use Racketmanager\Infrastructure\Migration\Migration_Runner;

/**
 * Delegates the database upgrade to the versioned migration runner.
 */
final readonly class Database_Upgrade_Runner implements Database_Upgrade_Runner_Interface {

    /**
     * @param Migration_Runner $runner Migration runner.
     */
    public function __construct( private Migration_Runner $runner ) {
    }

    /**
     * Run the database upgrade.
     *
     * @return Database_Upgrade_Result
     * @throws Database_Upgrade_Failed_Exception When a step fails.
     */
    public function run(): Database_Upgrade_Result {
        return $this->runner->run();
    }
}
