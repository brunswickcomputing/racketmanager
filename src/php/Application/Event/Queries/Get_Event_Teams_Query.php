<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Event\Queries;


final readonly class Get_Event_Teams_Query {
    public function __construct(
        public ?int $event_id = null,
        public ?string $event_name = null,
        public ?string $season = null,
        public string $template = '',
        public string|int|null $team = null
    ) {}

}
