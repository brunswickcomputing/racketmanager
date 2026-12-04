<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Commands;

use Racketmanager\Infrastructure\Wordpress\Request\Competition\League_Entry_Request_DTO;

/**
 * Command DTO for submitting a league competition entry.
 */
readonly class Submit_League_Entry_Command {
    /**
     * Creates a competition entry request with club, event, and administrative details.
     *
     * @param int|null          $competition_id The competition identifier.
     * @param string|null       $season The season name or identifier.
     * @param int|null          $club_id The club identifier.
     * @param string|null       $comments Additional comments for the entry.
     * @param bool              $acceptance Whether the entry terms have been accepted.
     * @param int|null          $num_courts_available The number of courts available, if provided.
     * @param array<int, mixed> $events_entered The events entered for the competition.
     * @param array<int, int>   $missed_event_ids The identifiers of missed events.
     * @param array<int, int>   $missed_team_ids The identifiers of missed teams.
     * @param array<int, int>   $empty_event_ids The identifiers of events with no entries.
     * @param int|null          $user_id The user identifier associated with the entry.
     * @param bool              $is_admin Whether the entry is being submitted by an administrator.
     *
     * @return void
     */
    public function __construct(
        public ?int $competition_id,
        public ?string $season,
        public ?int $club_id,
        public ?string $comments,
        public bool $acceptance,
        public ?int $num_courts_available = null,
        public array $events_entered = [],
        public array $missed_event_ids = [],
        public array $missed_team_ids = [],
        public array $empty_event_ids = [],
        public ?int $user_id = null,
        public bool $is_admin = false
    ) {
    }

    /**
     * Convert to League_Entry_Request_DTO for downstream service consumption.
     *
     * @return League_Entry_Request_DTO
     */
    public function to_request_dto(): League_Entry_Request_DTO {
        return new League_Entry_Request_DTO(
            competition_id: $this->competition_id,
            season: $this->season,
            club_id: $this->club_id,
            comments: $this->comments,
            acceptance: $this->acceptance,
            num_courts_available: $this->num_courts_available,
            events_entered: $this->events_entered,
            missed_event_ids: $this->missed_event_ids,
            missed_team_ids: $this->missed_team_ids,
            empty_event_ids: $this->empty_event_ids,
            user_id: $this->user_id,
            is_admin: $this->is_admin
        );
    }
}
