<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

use InvalidArgumentException;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Application\Admin\DTO\Admin_Message_List;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Domain\Team\Exceptions\Team_Not_Found_Exception;
use RuntimeException;
use Throwable;

/**
 * Handles team-related league administration commands.
 *
 * This handler validates command payloads, delegates league and standings mutations to domain services, and converts expected failures into user-facing action results.
 */
final readonly class League_Team_Handler {
    /**
     * Initialises the service with league, standings, and team repository dependencies.
     *
     * @param League_Service_Interface    $league_service The league service dependency.
     * @param Standings_Service_Interface $standings_service The standings service dependency.
     * @param Team_Repository_Interface   $team_repository The team repository dependency.
     *
     * @return void
     */
    public function __construct(
        private League_Service_Interface $league_service,
        private Standings_Service_Interface $standings_service,
        private Team_Repository_Interface $team_repository
    ) {
    }

    /**
     * Deletes selected teams from a league and returns the action result.
     *
     * The method validates all provided team IDs before deleting any team, returns a neutral result when no teams are selected, and converts delete failures into error results.
     *
     * @param Delete_League_Teams_Command $command The command containing the team IDs and optional season.
     * @param object                      $league The league object from which the teams should be deleted.
     *
     * @return Action_Result_DTO The result containing a success message, error message, or neutral response.
     */
    public function delete_teams( Delete_League_Teams_Command $command, object $league ): Action_Result_DTO {
        $season = $command->season ?? null;
        $teams  = isset( $command->team ) && is_array( $command->team ) ? $command->team : array();

        if ( empty( $teams ) ) {
            return new Action_Result_DTO();
        }

        if ( array_any( $teams, fn( $team_id ) => ! is_scalar( $team_id ) || ! ctype_digit( trim( (string) $team_id ) ) || (int) trim( (string) $team_id ) <= 0 ) ) {
            return new Action_Result_DTO(
                message: Admin_Message::INVALID_TEAM_ID->value,
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $messages = array();
        try {
            foreach ( $teams as $team_id ) {
                $this->league_service->delete_team( $league, intval( $team_id ), $season );
                $messages[] = Admin_Message::ITEM_DELETED->item( array( 'name' => intval( $team_id ) ) );
            }
        } catch ( RuntimeException | InvalidArgumentException $e ) {
            $dto = new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        return $dto ?? new Action_Result_DTO(
            message: new Admin_Message_List( $messages ),
            message_type: Admin_Message_Type::SUCCESS,
        );
    }

    /**
     * Withdraws the selected teams from a league.
     *
     * The method validates all submitted team IDs before changing league state, returns an empty result when no teams are selected, and converts handled withdrawal failures into an error result.
     *
     * @param Withdraw_League_Teams_Command $command Command carrying the optional season and selected team IDs.
     * @param object                        $league League object from which the teams should be withdrawn.
     *
     * @return Action_Result_DTO Result describing the successful withdrawals, a validation error, a handled service error, or an empty result.
     */
    public function withdraw_teams( Withdraw_League_Teams_Command $command, object $league ): Action_Result_DTO {
        $season = $command->season ?? null;
        $teams  = isset( $command->team ) && is_array( $command->team ) ? $command->team : array();

        if ( empty( $teams ) ) {
            return new Action_Result_DTO();
        }

        if ( array_any( $teams, fn( $team_id ) => ! is_scalar( $team_id ) || ! ctype_digit( trim( (string) $team_id ) ) || (int) trim( (string) $team_id ) <= 0 ) ) {
            return new Action_Result_DTO(
                message: Admin_Message::INVALID_TEAM_ID->value,
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $messages = array();
        try {
            foreach ( $teams as $team_id ) {
                $team = $team_id ? $this->team_repository->find_by_id( (int) $team_id ) : null;
                $this->league_service->withdraw_team( $league, intval( $team_id ), (string) $season );
                $team_title = ( $team && isset( $team->title ) ) ? $team->title : strval( $team_id );
                $messages[] = Admin_Message::ITEM_WITHDRAWN->item( array( 'name' => $team_title ) );
            }
        } catch ( RuntimeException | InvalidArgumentException $e ) {
            $dto = new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        return $dto ?? new Action_Result_DTO(
            message: new Admin_Message_List( $messages ),
            message_type: Admin_Message_Type::SUCCESS,
        );
    }

    /**
     * Adds selected teams to a league season and returns the admin action result.
     *
     * The method performs no action when required command data is missing, reports per-team add failures in the result message, and switches championship leagues to the preliminary tab after processing.
     *
     * @param Add_League_Teams_Command $command Command containing the league ID, season, team IDs, and event availability flag.
     * @param object                   $league League context used to determine post-action tab selection.
     *
     * @return Action_Result_DTO Result message, message type, and optional tab override for the admin response.
     */
    public function handle_add_teams( Add_League_Teams_Command $command, object $league ): Action_Result_DTO {
        $league_id = $command->league_id;
        $season    = isset( $command->season ) ? intval( $command->season ) : null;
        $teams     = isset( $command->team ) && is_array( $command->team ) ? $command->team : array();
        $has_event = $command->has_event;

        if ( empty( $teams ) || ! $has_event || null === $season || ! $league_id ) {
            return new Action_Result_DTO();
        }

        $messages  = array();
        $has_error = false;
        foreach ( $teams as $team_id ) {
            try {
                $this->league_service->add_team_to_league( intval( $team_id ), $league_id, $season );
                $messages[] = Admin_Message::TEAM_ADDED->item();
            } catch ( Team_Not_Found_Exception | League_Not_Found_Exception $e ) {
                $has_error  = true;
                $messages[] = $e->getMessage();
            }
        }

        $tab_override = ( isset( $league->is_championship ) && $league->is_championship ) ? 'preliminary' : null;

        return new Action_Result_DTO(
            message: new Admin_Message_List( $messages ),
            message_type: $has_error ? Admin_Message_Type::ERROR : Admin_Message_Type::SUCCESS,
            tab_override: $tab_override,
        );
    }

    /**
     * Handles ranking updates for the selected league teams.
     *
     * The method returns an empty result when no teams are selected and delegates ranking state changes to the league service.
     *
     * @param Rank_League_Teams_Command $command Ranking command containing the ranking type, team IDs, and ranking values.
     * @param object                    $league League instance whose teams should be ranked.
     *
     * @return Action_Result_DTO Result describing whether rankings were saved, unchanged, or skipped.
     *
     * @throws Throwable If the league service fails while ranking teams.
     */
    public function handle_ranking( Rank_League_Teams_Command $command, object $league ): Action_Result_DTO {
        $type     = $command->type;
        $team_ids = isset( $command->table_id ) ? array_values( $command->table_id ) : array();

        if ( empty( $team_ids ) ) {
            return new Action_Result_DTO();
        }

        $rank_values = array(
            'rank'          => $command->rank,
            'rating_points' => $command->rating_points,
            'js-active'     => $command->js_active ? 1 : 0,
        );
        $rank_args   = array_filter( $rank_values, static fn( $value ) => null !== $value );

        $ranking_performed = $this->league_service->rank_teams( $league, $type, $rank_args, $team_ids );
        if ( $ranking_performed ) {
            return new Action_Result_DTO(
                message: Admin_Message::TEAM_RANKING_SAVED->value,
                message_type: Admin_Message_Type::SUCCESS,
            );
        }

        return new Action_Result_DTO(
            message: Admin_Message::NO_UPDATES->value,
            message_type: Admin_Message_Type::WARNING,
        );
    }

    /**
     * Saves manually entered standings for a league.
     *
     * The method requires all standings fields to be present on the command, returns an empty result when any required field is missing, and delegates persistence of points, match totals, team IDs, and custom standings data to the standings service.
     *
     * @param Save_League_Standings_Command $command Command containing the manual standings values to save.
     * @param object                        $league League whose standings should be updated.
     *
     * @return Action_Result_DTO Result indicating a successful standings update or an empty result when required command data is missing.
     *
     * @throws Throwable If saving the manual standings fails in the standings service.
     */
    public function handle_manual_standings( Save_League_Standings_Command $command, object $league ): Action_Result_DTO {
        $required_keys = array( 'points_plus', 'points_minus', 'add_points', 'num_done_matches', 'num_won_matches', 'num_draw_matches', 'num_lost_matches', 'team_id', 'custom' );
        if ( array_any( $required_keys, fn( $key ) => ! isset( $command->{$key} ) ) ) {
            return new Action_Result_DTO();
        }

        $points = array(
            'points_plus'  => $command->points_plus,
            'points_minus' => $command->points_minus,
            'add_points'   => $command->add_points,
        );

        $matches = array(
            'num_done_matches' => $command->num_done_matches,
            'num_won_matches'  => $command->num_won_matches,
            'num_draw_matches' => $command->num_draw_matches,
            'num_lost_matches' => $command->num_lost_matches,
        );

        $this->standings_service->save_standings_manually( $league, $command->team_id, $points, $matches, $command->custom );

        return new Action_Result_DTO(
            message: Admin_Message::STANDINGS_TABLE_UPDATED->value,
            message_type: Admin_Message_Type::SUCCESS,
        );
    }
}
