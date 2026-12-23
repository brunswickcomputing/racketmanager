<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

use Racketmanager\Application\Settings\Display_Settings;

/**
 * Display Settings Interface.
 */
interface Display_Settings_Interface {
    /**
     * Display.
     *
     * @return Display_Settings
     */
    public function display(): Display_Settings;
}
