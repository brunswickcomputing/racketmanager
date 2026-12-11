<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Ports;

/**
 * Port for running the plugin database upgrade.
 */
interface Database_Upgrade_Runner_Interface {

    /**
     * Run the database upgrade. Failures surface as exceptions or captured output.
     *
     * @return void
     */
    public function run(): void;
}
