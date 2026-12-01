<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Login\Queries;

readonly class Get_Password_Lost_Form_Query {
    public function __construct(
        public bool $show_title = true,
        public ?string $errors = null,
        public ?string $checkemail = null,
        public bool $is_logged_in = false
    ) {}
}
