<?php
declare( strict_types=1 );
/**
 * Repository_Provider_Interface interface
 *
 * @package RacketManager
 * @subpackage Repositories
 */

namespace Racketmanager\Repositories\Interfaces;

/**
 * Interface to provide access to various repository ports in the system.
 */
interface Repository_Provider_Interface {
    public function get_event_repository(): Event_Repository_Interface;

    public function get_competition_repository(): Competition_Repository_Interface;

    public function get_league_repository(): League_Repository_Interface;

    public function get_league_team_repository(): League_Team_Repository_Interface;

    public function get_team_repository(): Team_Repository_Interface;

    public function get_player_repository(): Player_Repository_Interface;

    public function get_rubber_repository(): Rubber_Repository_Interface;

    public function get_results_checker_repository(): Results_Checker_Repository_Interface;

    public function get_results_report_repository(): Results_Report_Repository_Interface;

    public function get_result_repository(): Result_Repository_Interface;

    public function get_fixture_repository(): Fixture_Repository_Interface;

    public function get_club_repository(): Club_Repository_Interface;
}
