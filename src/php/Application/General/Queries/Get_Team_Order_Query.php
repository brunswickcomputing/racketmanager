<?php
declare( strict_types=1 );

namespace Racketmanager\Application\General\Queries;


class Get_Team_Order_Query {
    public function __construct(
        public readonly ?string $template = null
    ) {}

}
