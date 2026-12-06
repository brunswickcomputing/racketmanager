<?php
declare( strict_types=1 );
/**
 * League_Player_Entry_DTO API: League_Player_Entry_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Domain\DTO\League
 */

namespace Racketmanager\Domain\DTO\League;

/**
 * Class to represent a player's entry in a league team.
 */
readonly class League_Player_Entry_DTO {

    /**
     * League_Player_Entry_DTO constructor.
     *
     * @param int $team_id Team ID.
     * @param int $league_team_id League-Team link ID.
     */
    public function __construct(
        public int $team_id,
        public int $league_team_id,
    ) {}

    /**
     * Create from database row object.
     *
     * @param object $data Database row object.
     * @return self
     */
    public static function from_object( object $data ): self {
        return new self(
            team_id: (int) ( $data->team_id ?? 0 ),
            league_team_id: (int) ( $data->league_team_id ?? 0 ),
        );
    }
}
