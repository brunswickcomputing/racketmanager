<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Commands;

use Racketmanager\Infrastructure\Wordpress\Request\Competition\Cup_Entry_Request_DTO;

/**
 * Represents an immutable command for submitting a club's cup entry.
 */
readonly class Submit_Cup_Entry_Command {
    /**
     * Creates a competition entry request with club, user, acceptance, and entered event details.
     *
     * @param int|null    $competition_id The competition identifier.
     * @param string|null $season The competition season.
     * @param int|null    $club_id The club identifier.
     * @param bool        $acceptance Whether the entry terms have been accepted.
     * @param string|null $comments Optional entry comments.
     * @param array       $events_entered The events entered for the competition.
     * @param int|null    $user_id The user identifier.
     * @param bool        $is_admin Whether the request is made by an administrator.
     *
     * @return void
     */
    public function __construct(
        public ?int $competition_id,
        public ?string $season,
        public ?int $club_id,
        public bool $acceptance,
        public ?string $comments,
        public array $events_entered = [],
        public ?int $user_id = null,
        public bool $is_admin = false
    ) {
    }

    /**
     * Convert to Cup_Entry_Request_DTO for downstream service consumption.
     *
     * @return Cup_Entry_Request_DTO
     */
    public function to_request_dto(): Cup_Entry_Request_DTO {
        return new Cup_Entry_Request_DTO(
            competition_id: $this->competition_id,
            season: $this->season,
            club_id: $this->club_id,
            acceptance: $this->acceptance,
            comments: $this->comments,
            events_entered: $this->events_entered,
            user_id: $this->user_id,
            is_admin: $this->is_admin
        );
    }
}
