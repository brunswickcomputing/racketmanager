<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\DTOs;

use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Tournament\Tournament;

/**
 * Result DTO for Get_Competition_Entry_Handler.
 */
final readonly class Competition_Entry_Result {
    /**
     * Constructor.
     *
     * The type identifies the entry flow: tournament, cup, league or clubs list.
     *
     * @param string          $type entry flow type.
     * @param Tournament|null $tournament tournament, if the entry is for a tournament.
     * @param Player|null     $player player, if the entry is for a player.
     * @param object|null     $competition competition entity.
     * @param object|null     $club club entity.
     * @param array           $clubs clubs available for selection.
     * @param string          $season season name.
     * @param array           $competition_season competition season data.
     * @param array           $events events available for entry.
     * @param array           $ladies_teams ladies teams.
     * @param array           $mens_teams mens teams.
     * @param array           $mixed_teams mixed teams.
     * @param string|null     $date_closing closing date of the entry window.
     * @param array           $player_entries existing player entries.
     * @param array           $club_memberships club memberships.
     * @param object|null     $tournament_entry tournament entry.
     * @param int             $user_id current user identifier.
     * @param bool            $can_manage whether the current user can manage the entry.
     * @param string          $template template name.
     * @param string|null     $error_message error message, if any.
     *
     * @return void
     */
    public function __construct(
        public string $type = '',
        public ?Tournament $tournament = null,
        public ?Player $player = null,
        public ?object $competition = null,
        public ?object $club = null,
        public array $clubs = [],
        public string $season = '',
        public array $competition_season = [],
        public array $events = [],
        public array $ladies_teams = [],
        public array $mens_teams = [],
        public array $mixed_teams = [],
        public ?string $date_closing = null,
        public array $player_entries = [],
        public array $club_memberships = [],
        public ?object $tournament_entry = null,
        public int $user_id = 0,
        public bool $can_manage = false,
        public string $template = '',
        public ?string $error_message = null
    ) {}

    /**
     * Create a result carrying an error message.
     *
     * @param string $message error message.
     *
     * @return self
     */
    public static function error( string $message ): self {
        return new self( error_message: $message );
    }

    /**
     * Whether the result carries an error message.
     *
     * @return bool
     */
    public function is_error(): bool {
        return null !== $this->error_message;
    }
}
