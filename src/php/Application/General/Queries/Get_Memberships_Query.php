<?php
declare( strict_types=1 );

namespace Racketmanager\Application\General\Queries;


class Get_Memberships_Query {
    public function __construct(
        public readonly ?string $template = null,
        public readonly bool $is_logged_in = false,
        public readonly ?int $user_id = null
    ) {}

}
