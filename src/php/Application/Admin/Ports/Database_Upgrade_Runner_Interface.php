<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Ports;

use Racketmanager\Application\Admin\DTO\Database_Upgrade_Result;
use Racketmanager\Application\Admin\Exceptions\Database_Upgrade_Failed_Exception;

/**
 * Port for running the plugin database upgrade.
 */
interface Database_Upgrade_Runner_Interface {

    /**
     * Run the database upgrade.
     *
     * @return Database_Upgrade_Result
     * @throws Database_Upgrade_Failed_Exception When a step fails.
     */
    public function run(): Database_Upgrade_Result;
}
