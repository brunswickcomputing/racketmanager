<?php
declare( strict_types=1 );
/**
 * League_Standings_DTO API: League_Standings_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Domain
 */

namespace Racketmanager\Domain\DTO\League;

use Racketmanager\Domain\Enums\Team_Profile;

/**
 * Class to implement the League Standings Data Transfer Object
 */
readonly class League_Standings_DTO {

    /**
     * Initialises a team standing record with league, season, performance, ranking, and profile data.
     *
     * @param int          $id Identifier.
     * @param int          $league_id League Identifier.
     * @param int          $team_id Team Identifier.
     * @param string       $team_name Team Name.
     * @param int          $season Season.
     * @param float        $points Points.
     * @param int          $done_matches Number of matches played.
     * @param int          $won_matches Number of matches won.
     * @param int          $lost_matches Number of matches lost.
     * @param int          $drawn_matches Number of matches drawn.
     * @param int          $rank Ranking.
     * @param float        $rating Rating.
     * @param Team_Profile $profile Team Profile.
     * @param string       $status Status.
     * @param array|null   $additional_info Additional Information.
     *
     * @return void
     */
    public function __construct(
        public int $id,
        public int $league_id,
        public int $team_id,
        public string $team_name,
        public int $season,
        public float $points,
        public int $done_matches,
        public int $won_matches,
        public int $lost_matches,
        public int $drawn_matches,
        public int $rank,
        public float $rating,
        public Team_Profile $profile,
        public string $status,
        public array|null $additional_info
    ) {}
}
