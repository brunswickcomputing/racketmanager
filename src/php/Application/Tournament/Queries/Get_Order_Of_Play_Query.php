<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

final class Get_Order_Of_Play_Query {
    public function __construct(
        public readonly int|string|null $tournament_id = null,
        public readonly int|string|null $competition_id = null,
        public readonly ?string $season = null,
        public readonly string $template = ''
    ) {}
}
