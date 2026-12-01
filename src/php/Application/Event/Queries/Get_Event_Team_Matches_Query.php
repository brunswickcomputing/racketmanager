<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Event\Queries;


final readonly class Get_Event_Team_Matches_Query {
    public function __construct(
        public ?int $event_id = null,
        public ?string $event_name = null,
        public int|string|null $team_id = null,
        public string $template = '',
        public ?string $season = null
    ) {}

}
