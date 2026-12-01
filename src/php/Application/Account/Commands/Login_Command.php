<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Account\Commands;

/**
 * Command for user login via AJAX.
 */
readonly class Login_Command {
    public function __construct(
        public ?string $user_login,
        public ?string $user_password,
        public ?string $redirect_to = null
    ) {
    }
}
