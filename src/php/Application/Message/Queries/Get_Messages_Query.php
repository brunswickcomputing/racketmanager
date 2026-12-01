<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Message\Queries;

class Get_Messages_Query {
    public function __construct(
        public readonly string $template = '',
        public readonly bool $is_logged_in = false,
        public readonly ?int $user_id = null
    ) {}
}
