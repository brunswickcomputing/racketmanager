<?php
/**
 * Result_Repository_Interface interface
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Repositories
 */

declare( strict_types=1 );

namespace Racketmanager\Domain\Result\Ports;

/**
 * Interface to implement the Result repository
 */
interface Result_Repository_Interface {
    /**
     * Update fixture result in database.
     *
     * @param int         $fixture_id Fixture ID.
     * @param array       $data Result data.
     * @param string|null $user_team User team.
     * @param int|null    $user_id User ID.
     *
     * @return bool
     */
    public function update_result( int $fixture_id, array $data, ?string $user_team = null, ?int $user_id = null ): bool;

    /**
     * Update aggregate tie result in database.
     *
     * @param int   $fixture_id Fixture ID.
     * @param float $home_points_tie Points for home team.
     * @param float $away_points_tie Points for away team.
     * @param int   $winner_id_tie Winner ID.
     * @param int   $loser_id_tie Loser ID.
     *
     * @return bool
     */
    public function update_result_tie( int $fixture_id, float $home_points_tie, float $away_points_tie, int $winner_id_tie, int $loser_id_tie ): bool;

    /**
     * Delete results report for a fixture.
     *
     * @param int $fixture_id Fixture ID.
     *
     * @return bool
     */
    public function delete_results_report( int $fixture_id ): bool;

    /**
     * Save the results report for a fixture.
     *
     * @param int   $fixture_id Fixture ID.
     * @param mixed $report_data Results report data.
     *
     * @return bool|int
     */
    public function save_results_report( int $fixture_id, mixed $report_data ): bool|int;
}
