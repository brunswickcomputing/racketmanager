<?php
declare( strict_types=1 );
/**
 * League_Entry_Request_DTO API: League_Entry_Request_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Application/Competition/DTO
 */

namespace Racketmanager\Application\Competition\DTO;

/**
 * Class to implement the League Entry Request Data Transfer Object
 *
 * Built from raw request data by Infrastructure\Wordpress\Request\Competition\Competition_Entry_Request_Factory.
 */
readonly class League_Entry_Request_DTO {

    /**
     * @param array<int|string, mixed> $events_entered   Parsed entered event data.
     * @param int[]                    $missed_event_ids Event IDs the user did NOT check.
     * @param array<int, int[]>        $missed_team_ids  [event_id => [missed_team_id, ...]].
     * @param int[]                    $empty_event_ids  Event IDs selected with zero teams.
     */
    public function __construct(
        public ?int $competition_id = null,
        public ?string $season = null,
        public ?int $club_id = null,
        public ?string $comments = null,
        public bool $acceptance = false,
        public ?int $num_courts_available = null,
        public array $events_entered = [],
        public array $missed_event_ids = [],
        public array $missed_team_ids = [],
        public array $empty_event_ids = [],
        public ?int $user_id = null,
        public bool $is_admin = false
    ) {
    }
}
