<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

final class Get_Tournament_Events_Query {
    public function __construct(
        public readonly int|string|null $tournament_id = null,
        public readonly int|string|null $event_id = null
    ) {}
}
