<?php
declare( strict_types=1 );

namespace Racketmanager\Application\General\Queries;


class Get_Purchase_Order_Query {
    public function __construct(
        public readonly int $id = 0,
        public readonly ?string $modal = null,
        public readonly ?string $template = null
    ) {}

}
