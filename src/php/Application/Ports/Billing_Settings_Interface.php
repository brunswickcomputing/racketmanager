<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

use Racketmanager\Application\Settings\Billing_Settings;

/**
 * Billing Settings Interface.
 */
interface Billing_Settings_Interface {
    /**
     * Billing.
     *
     * @return Billing_Settings
     */
    public function billing(): Billing_Settings;
}
