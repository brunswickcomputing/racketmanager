<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Event\DTOs;

/**
 * Result DTO for Get_Event_Teams_Handler.
 */
final readonly class Event_Teams_Result {
    /**
     * Create the result.
     *
     * @param object|null $event Event.
     * @param object|null $team Selected team.
     * @param array       $teams Event teams.
     * @param string      $curr_season Current season.
     * @param string      $template Template name.
     * @param object|null $team_details Selected team details.
     * @param string|null $error_message Error message.
     * @param bool        $user_can_edit_team Whether the current user may edit the selected team.
     */
    public function __construct(
        public ?object $event = null,
        public ?object $team = null,
        public array $teams = [],
        public string $curr_season = '',
        public string $template = 'teams',
        public ?object $team_details = null,
        public ?string $error_message = null,
        public bool $user_can_edit_team = false
    ) {}

    /**
     * Create an error result.
     *
     * @param string $message Error message.
     *
     * @return self
     */
    public static function error( string $message ): self {
        return new self( error_message: $message );
    }

    /**
     * Whether the result is an error.
     *
     * @return bool
     */
    public function is_error(): bool {
        return null !== $this->error_message;
    }
}
