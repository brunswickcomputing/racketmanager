<?php
declare( strict_types=1 );
/**
 * WordPress user capability adapter.
 *
 * @package    RacketManager
 * @subpackage Infrastructure/Wordpress/Auth
 */

namespace Racketmanager\Infrastructure\Wordpress\Auth;

use Racketmanager\Application\Ports\User_Capability_Interface;

/**
 * Capability checks via WordPress.
 */
final class Wp_User_Capability implements User_Capability_Interface {
    /**
     * Whether a user has a capability.
     *
     * @param int    $user_id    User id.
     * @param string $capability Capability.
     *
     * @return bool
     */
    public function user_can( int $user_id, string $capability ): bool {
        return (bool) user_can( $user_id, $capability );
    }
}
