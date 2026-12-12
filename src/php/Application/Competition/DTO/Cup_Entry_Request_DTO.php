<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\DTO;

use stdClass;

/**
 * Class to implement the Cup Entry Request Data Transfer Object
 *
 * Built from raw request data by Infrastructure\Wordpress\Request\Competition\Competition_Entry_Request_Factory.
 */
readonly class Cup_Entry_Request_DTO {

    /**
     * @param array<int|string, stdClass> $events_entered Map of [event_id] => team_object.
     */
    public function __construct(
        public ?int $competition_id = null,
        public ?string $season = null,
        public ?int $club_id = null,
        public bool $acceptance = false,
        public ?string $comments = null,
        public array $events_entered = [],
        public ?int $user_id = null,
        public bool $is_admin = false
    ) {
    }
}
