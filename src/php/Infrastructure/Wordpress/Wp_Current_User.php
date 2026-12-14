<?php
declare( strict_types=1 );

/**
 * WordPress current user adapter.
 *
 * @package RacketManager
 * @subpackage Infrastructure
 */

namespace Racketmanager\Infrastructure\Wordpress;

use Racketmanager\Application\Ports\Current_User_Interface;

/**
 * Current user via WordPress.
 */
final class Wp_Current_User implements Current_User_Interface {
    /**
     * Current user id.
     *
     * @return int
     */
    public function id(): int {
        return (int) get_current_user_id();
    }

    /**
     * Whether the current user has a capability.
     *
     * @param string $capability Capability.
     *
     * @return bool
     */
    public function can( string $capability ): bool {
        return (bool) current_user_can( $capability );
    }
}
