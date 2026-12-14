<?php
declare( strict_types=1 );

/**
 * Current user port.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Ports;

/**
 * Access to the current authenticated user.
 */
interface Current_User_Interface {
    /**
     * Current user id, 0 when not logged in.
     *
     * @return int
     */
    public function id(): int;

    /**
     * Whether the current user has a capability.
     *
     * @param string $capability Capability name.
     *
     * @return bool
     */
    public function can( string $capability ): bool;
}
