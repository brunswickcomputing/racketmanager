<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Account\Commands;

/**
 * Command for requesting a password reset via AJAX.
 */
readonly class Reset_Password_Command {
    public function __construct(
        public ?string $user_login
    ) {
    }
}
