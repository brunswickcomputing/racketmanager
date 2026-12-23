<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

use Racketmanager\Application\Settings\Roster_Policy;

/**
 * Roster Policy Interface.
 */
interface Roster_Policy_Interface {
    /**
     * Rosters.
     *
     * @return Roster_Policy
     */
    public function rosters(): Roster_Policy;
}
