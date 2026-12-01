<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

final class Get_Latest_Tournament_Query {
    public function __construct(
        public readonly ?string $age_group = null,
        public readonly string $template = ''
    ) {}
}
