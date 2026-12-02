<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Ports;

/**
 * Port contract for player roster configuration policies.
 */
interface Player_Roster_Policy_Interface {
    /**
     * Determines whether an LTA Tennis Number (BTM) is required for player registration.
     */
    public function is_lta_number_required(): bool;
}
