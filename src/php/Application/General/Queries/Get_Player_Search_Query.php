<?php
declare( strict_types=1 );

namespace Racketmanager\Application\General\Queries;


class Get_Player_Search_Query {
    public function __construct(
        public readonly ?string $search = null,
        public readonly ?string $template = null
    ) {}

}
