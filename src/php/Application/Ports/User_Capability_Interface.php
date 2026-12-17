<?php
declare( strict_types=1 );
/**
 * User capability port.
 *
 * @package    RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Ports;

/**
 * Capability checks for an arbitrary user.
 */
interface User_Capability_Interface {
    /**
     * Whether a user has a capability.
     *
     * @param int    $user_id    User id.
     * @param string $capability Capability.
     *
     * @return bool
     */
    public function user_can( int $user_id, string $capability ): bool;
}
