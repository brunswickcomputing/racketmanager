<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Account\Commands;

/**
 * Command for updating user account details via AJAX.
 */
readonly class Update_Account_Command {
    public function __construct(
        public ?string $username,
        public ?string $firstname,
        public ?string $lastname,
        public ?string $contactno,
        public ?string $gender,
        public ?int $btm,
        public ?int $year_of_birth,
        public ?string $password,
        public ?string $re_password,
        public array $opt_ins = array()
    ) {
    }
}
