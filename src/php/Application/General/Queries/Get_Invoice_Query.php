<?php
declare( strict_types=1 );

namespace Racketmanager\Application\General\Queries;


class Get_Invoice_Query {
    public function __construct(
        public readonly int $id = 0,
        public readonly ?string $template = null
    ) {}

}
