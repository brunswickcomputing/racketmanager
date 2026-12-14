<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Queries;

use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;

/**
 * Reads active membership in either team of a fixture.
 */
final readonly class Fixture_Club_Membership_Query {
    /**
     * @param Club_Repository_Interface $club_repository Repository used for active club membership.
     */
    public function __construct( private Club_Repository_Interface $club_repository ) {
    }

    /**
     * @param int|string|null $home_team_id Home team reference.
     * @param int|string|null $away_team_id Away team reference.
     * @param int|null        $user_id Current user id; null skips membership lookups.
     * @return bool Whether the player belongs to either team's club.
     */
    public function is_player_in_either_club( int|string|null $home_team_id, int|string|null $away_team_id, ?int $user_id ): bool {
        if ( null === $user_id || $user_id <= 0 ) {
            return false;
        }

        foreach ( array( $home_team_id, $away_team_id ) as $team_id ) {
            if ( ! is_numeric( $team_id ) || (int) $team_id <= 0 ) {
                continue;
            }
            if ( $this->club_repository->is_player_in_club(
                array(
                    'team'   => (int) $team_id,
                    'player' => $user_id,
                    'active' => true,
                )
            ) ) {
                return true;
            }
        }

        return false;
    }
}
