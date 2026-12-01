<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Event\Queries;



final readonly class Get_Event_Query {
    public function __construct(
        public ?int $event_id = null,
        public ?string $event_name = null,
        public ?string $season = null,
        public ?string $tab = null,
        public string|int $post_id = '',
        public string $pagename = '',
        public bool $is_singular = false
    ) {}

}
