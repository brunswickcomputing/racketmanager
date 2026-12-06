<?php
declare( strict_types=1 );
/**
 * League_Team_Repository_Interface interface
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Repositories
 */

namespace Racketmanager\Domain\Competition\Ports;

use Racketmanager\Domain\Ports\Repository_Interface;
use Racketmanager\Domain\Competition\League_Team;
use Racketmanager\Domain\DTO\League\League_Player_Entry_DTO;

/**
 * Interface to implement the League Team repository
 */
interface League_Team_Repository_Interface extends Repository_Interface {
    public function hydrate( object $row ): League_Team;
    public function save( object $entity ): bool|int;
    public function delete( int $id ): bool;
    public function find( int|string $id ): ?League_Team;
    public function find_by_id( int|string|null $id ): ?League_Team;
    public function update_constitution( int $table_id, int $league_id, string $status ): bool;
    public function set_constitution_rank( int $table_id, int $league_id, int $rank, string $status, string|int $profile ): bool;
    public function amend_points( int $table_id, float $points ): bool;
    public function update_details( int $table_id, int $captain, string $match_day, string $match_time ): bool;
    /**
     * Update the group assigned to a league table entry.
     *
     * @param int    $id    League table entry identifier.
     * @param string $group Group to set.
     *
     * @return bool True if the update query completed successfully, false otherwise.
     */
    public function update_group( int $id, string $group ): bool;
    public function update_stats(
        int $table_id,
        int $done_matches,
        int $won_matches,
        int $draw_matches,
        int $lost_matches,
        float $points_plus,
        float $points_minus,
        int $points_2_plus,
        int $points_2_minus,
        float $add_points,
        array $custom = array()
    ): bool;
    public function find_club_ids_where_player_is_captain( int $player_id, ?int $club_id = null ): array;
    public function find_by_event_id( ?int $event_id, ?int $season = null, ?int $team_id = null, ?int $club_id = null ): array;
    /**
     * @param int[] $event_ids
     * @return string[] titles of teams without a match day.
     */
    public function find_teams_missing_match_day( array $event_ids, string $season ): array;
    public function get_clubs_by_event_id( ?int $event_id, ?int $season = null ): array;
    public function get_clubs_by_competition_id( ?int $competition_id, ?int $season = null ): array;
    public function find_teams_to_withdraw_from_league( int $club_id, string $season, int $event_id, array $team_ids ): array;
    public function player_already_entered_league( int $player_id, int $league_id, int $season ): ?League_Player_Entry_DTO;
    public function find_player_teams_by_player_for_events( int $player_id, array $event_ids, int $season ): array;
    public function find_league_standings( int $league_id, int $season ): array;
    public function get_teams_by_league_and_season( int $league_id, int $season ): array;
    public function find_by_team_league_and_season( int $team_id, int $league_id, int $season ): ?League_Team;
}
