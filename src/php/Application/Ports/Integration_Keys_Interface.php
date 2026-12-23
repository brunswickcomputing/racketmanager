<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

use Racketmanager\Application\Settings\Integration_Keys;

/**
 * Integration Keys Interface.
 */
interface Integration_Keys_Interface {
    /**
     * Keys.
     *
     * @return Integration_Keys
     */
    public function keys(): Integration_Keys;
}
