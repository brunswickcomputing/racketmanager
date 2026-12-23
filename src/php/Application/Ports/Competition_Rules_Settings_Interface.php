<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

use Racketmanager\Application\Settings\Competition_Rules_Settings;

/**
 * Competition Rules Settings Interface.
 */
interface Competition_Rules_Settings_Interface {
    /**
     * @param string $section Competition type, "checks" or "championship".
     */
    public function for_section( string $section ): Competition_Rules_Settings;
}
