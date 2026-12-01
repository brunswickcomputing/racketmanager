<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Login\Queries;

readonly class Get_Member_Account_Form_Query {
    public function __construct(
        public bool $is_logged_in = false,
        public ?int $user_id = null
    ) {}
}
