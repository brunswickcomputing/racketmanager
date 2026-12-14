<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Support;

use Racketmanager\Application\Ports\Current_User_Interface;

/**
 * Test double with a fixed user id and capability answer.
 */
final readonly class Fixed_Current_User implements Current_User_Interface {
    /**
     * Initialises the double.
     *
     * @param int  $user_id User id, 0 for logged out.
     * @param bool $allowed Whether every capability check passes.
     */
    public function __construct( private int $user_id = 0, private bool $allowed = false ) {}

    /**
     * Current user id.
     *
     * @return int
     */
    public function id(): int {
        return $this->user_id;
    }

    /**
     * Capability check.
     *
     * @param string $capability Capability.
     *
     * @return bool
     */
    public function can( string $capability ): bool {
        return $this->allowed;
    }
}
