<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

final class Get_Tournament_Overview_Query {
    public function __construct(
        public readonly int|string|null $tournament_id = null,
        public readonly string $template = ''
    ) {}
}
