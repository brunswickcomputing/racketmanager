<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Support;

use Racketmanager\Application\Ports\Current_User_Interface;

/**
 * Test double for a logged-out visitor.
 */
final class Null_Current_User implements Current_User_Interface {
    /**
     * Logged out.
     *
     * @return int
     */
    public function id(): int {
        return 0;
    }

    /**
     * No capabilities.
     *
     * @param string $capability Capability.
     *
     * @return bool
     */
    public function can( string $capability ): bool {
        return false;
    }
}
