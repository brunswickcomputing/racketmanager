<?php
declare( strict_types=1 );

namespace Racketmanager\Application\General\Queries;


class Get_Alert_Query {
    public function __construct(
        public readonly string $msg = '',
        public readonly string $type = '',
        public readonly ?string $template = null
    ) {}

}
