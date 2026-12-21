<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Fixture;

use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Status_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Fixture_Message_Lookup;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Manager_Interface;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Stage;
use Racketmanager\Domain\DTO\Fixture\Fixture_Confirmation_Context;
use Racketmanager\Domain\DTO\Fixture\Fixture_Reset_Response;
use Racketmanager\Application\Fixture\DTO\Fixture_Result_Update_Request;
use Racketmanager\Application\Fixture\DTO\Team_Result_Update_Request;
use Racketmanager\Application\Fixture\DTO\Team_Result_Confirmation_Request;
use Racketmanager\Domain\DTO\Fixture\Fixture_Update_Response;
use Racketmanager\Domain\DTO\Fixture\Team_Result_Response;
use Racketmanager\Domain\DTO\Player\Player_Warnings_Response;
use Racketmanager\Domain\DTO\Rubber\Rubber_Update_Request;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Services\Result\Rubber_Result_Manager;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Notification_Requested_Event;
use Racketmanager\Domain\Enums\Fixture\Fixture_Update_Status;
use Racketmanager\Domain\Enums\Fixture_Reset_Status;
use Racketmanager\Domain\Fixture\Championship_Tie_Policy;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Result\Result;
use Racketmanager\Domain\Scoring\Scoring_Context;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Validation_Exception;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Services\Competition\Knockout_Progression_Service;
use Racketmanager\Domain\Result\Result_Factory;
use Racketmanager\Domain\Scoring\Services\Result_Calculator;
use Racketmanager\Services\Result_Service;
use Racketmanager\Services\Validator\Score_Validation_Service;
use Racketmanager\Services\Validator\Player_Validation_Service;

use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Application\Fixture\Validators\Fixture_Result_Input_Validator;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Services\Result\Result_Reporting_Service;

/**
 * Service for managing fixture results and state transitions.
 */
class Fixture_Result_Manager implements Fixture_Result_Manager_Interface {

    /**
     *   Construct.
     *
     * @param Result_Reporting_Service             $result_reporting_service Parameter value.
     * @param Result_Service                       $result_service Parameter value.
     * @param Knockout_Progression_Service         $progression_service Parameter value.
     * @param Fixture_Finalization_Service         $finalization_service Parameter value.
     * @param League_Service_Interface             $league_service Parameter value.
     * @param Score_Validation_Service             $score_validator Parameter value.
     * @param Settings_Service_Interface           $settings_service Parameter value.
     * @param Registration_Service_Interface       $registration_service Parameter value.
     * @param Player_Validation_Service            $player_validator Parameter value.
     * @param Domain_Event_Dispatcher_Interface    $event_dispatcher Parameter value.
     * @param Team_Repository_Interface            $team_repository Parameter value.
     * @param League_Team_Repository_Interface     $league_team_repository Parameter value.
     * @param League_Repository_Interface          $league_repository Parameter value.
     * @param Rubber_Repository_Interface          $rubber_repository Parameter value.
     * @param Results_Checker_Repository_Interface $results_checker_repository Parameter value.
     * @param Fixture_Repository_Interface         $fixture_repository Parameter value.
     * @param Rubber_Result_Manager                $rubber_manager Parameter value.
     * @param Fixture_Permission_Service_Interface $permission_service Parameter value.
     * @param Standings_Service_Interface          $standings_service Parameter value.
     * @param Clock_Interface                      $clock Clock.
     * @param ?Fixture_Maintenance_Service         $fixture_maintenance_service Parameter value.
     * @param Result_Calculator                    $result_calculator Parameter value.
     */
    public function __construct(
        private readonly Result_Reporting_Service $result_reporting_service,
        private readonly Result_Service $result_service,
        private readonly Knockout_Progression_Service $progression_service,
        private readonly Fixture_Finalization_Service $finalization_service,
        private readonly League_Service_Interface $league_service,
        private readonly Score_Validation_Service $score_validator,
        private readonly Settings_Service_Interface $settings_service,
        private readonly Registration_Service_Interface $registration_service,
        private readonly Player_Validation_Service $player_validator,
        private readonly Domain_Event_Dispatcher_Interface $event_dispatcher,
        private readonly Team_Repository_Interface $team_repository,
        private readonly League_Team_Repository_Interface $league_team_repository,
        private readonly League_Repository_Interface $league_repository,
        private readonly Rubber_Repository_Interface $rubber_repository,
        private readonly Results_Checker_Repository_Interface $results_checker_repository,
        private readonly Fixture_Repository_Interface $fixture_repository,
        private readonly Rubber_Result_Manager $rubber_manager,
        private readonly Fixture_Permission_Service_Interface $permission_service,
        private readonly Standings_Service_Interface $standings_service,
        private Clock_Interface $clock,
        private ?Fixture_Maintenance_Service $fixture_maintenance_service = null,
        private readonly Result_Calculator $result_calculator = new Result_Calculator()
    ) {
    }

    /**
     * Get fixture maintenance service.
     */
    public function get_fixture_maintenance_service(): ?Fixture_Maintenance_Service {
        return $this->fixture_maintenance_service;
    }

    /**
     * Set fixture maintenance service.
     *
     * @param Fixture_Maintenance_Service $fixture_maintenance_service Parameter value.
     */
    public function set_fixture_maintenance_service( Fixture_Maintenance_Service $fixture_maintenance_service ): void {
        $this->fixture_maintenance_service = $fixture_maintenance_service;
    }

    /**
     * Ensure maintenance service.
     *
     * @throws \LogicException When an error occurs.
     */
    private function ensure_maintenance_service(): void {
        if ( ! isset( $this->fixture_maintenance_service ) ) {
            throw new \LogicException( 'Fixture_Maintenance_Service has not been set.' );
        }
    }

    /**
     * Handle fixture result update.
     *
     * @param Fixture                       $fixture Parameter value.
     * @param Fixture_Result_Update_Request $request Parameter value.
     * @throws League_Not_Found_Exception When an error occurs.
     * @throws Fixture_Validation_Exception When an error occurs.
     */
    public function handle_fixture_result_update( Fixture $fixture, Fixture_Result_Update_Request $request ): Fixture_Update_Response {
        $league_id = $fixture->get_league_id();
        $league    = $league_id ? $this->league_service->get_league( $league_id ) : null;
        if ( ! $league ) {
            throw new League_Not_Found_Exception( Fixture_Message_Lookup::league_not_found_for_fixture( $fixture->get_id() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $is_update_allowed = $this->is_update_allowed( $fixture );
        $permission_check  = $this->permission_service->can_player_enter_result( $is_update_allowed, $request->sets );
        if ( $permission_check->is_denied() ) {
            throw new Fixture_Validation_Exception(
                $permission_check->get_error_messages(), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
                $permission_check->get_error_fields() // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            );
        }

        $scoring_context = new Scoring_Context(
            num_sets_to_win: (int) $league->num_sets_to_win,
            scoring_type: $league->scoring ?? 'TB',
            point_rule: $league->get_point_rule(),
            is_championship: $league->is_championship,
            final_round: $fixture->get_final(),
            num_rubbers: (int) $league->num_rubbers,
            leg: $fixture->get_leg(),
            num_sets: (int) $league->num_sets
        );

        // 1. Validate the match score using extracted logic
        $this->score_validator->validate( $scoring_context, $request->sets, $request->match_status, 'set_' );

        if ( $this->score_validator->get_error() ) {
            throw new Fixture_Validation_Exception(
                $this->score_validator->get_err_msgs(), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
                $this->score_validator->get_err_flds() // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            );
        }

        $status = Fixture_Status::COMPLETE->value;
        $custom = $fixture->get_custom() ?: [];

        switch ( $request->match_status ) {
            case 'walkover_player1':
                $custom['walkover'] = 'home';
                $status             = Fixture_Status::WALKOVER->value;
                break;
            case 'walkover_player2':
                $custom['walkover'] = 'away';
                $status             = Fixture_Status::WALKOVER->value;
                break;
            case 'retired_player1':
                $custom['retired'] = 'home';
                $status            = Fixture_Status::RETIRED->value;
                break;
            case 'retired_player2':
                $custom['retired'] = 'away';
                $status            = Fixture_Status::RETIRED->value;
                break;
            case 'share':
                $custom['share'] = 'true';
                $status          = Fixture_Status::SHARED->value;
                break;
            case 'abandoned':
                $custom['abandoned'] = 'true';
                $status              = Fixture_Status::ABANDONED->value;
                break;
            case 'cancelled':
                $custom['cancelled'] = 'true';
                $status              = Fixture_Status::CANCELLED->value;
                break;
            default:
                break;
        }

        $custom['sets'] = $request->sets;

        $result_data = [
            'status' => $status,
            'custom' => $custom,
            'sets'   => $request->sets,
        ];

        $result = Result_Factory::from_array( $result_data, $fixture->get_home_team(), $fixture->get_away_team() );

        if ( ! $fixture->get_date_result_entered() ) {
            $fixture->set_date_result_entered( date( 'Y-m-d H:i:s' ) ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
        }

        $this->assign_approver_to_fixture( $fixture, $is_update_allowed->user_team );

        if ( 'Y' === $request->confirmed ) {
            return $this->confirm_result( $fixture, '', null, $result );
        }

        return $this->update_result( $fixture, $result, $request->confirmed );
    }

    /**
     * Handle result update for a team fixture.
     *
     * @param Fixture                    $fixture parameter value.
     * @param Team_Result_Update_Request $request parameter value.
     *
     * @return Team_Result_Response
     * @throws Fixture_Validation_Exception When an error occurs.
     * @throws League_Not_Found_Exception When an error occurs.
     */
    public function handle_team_result_update( Fixture $fixture, Team_Result_Update_Request $request ): Team_Result_Response {
        $league = $this->get_league_for_fixture( $fixture );

        $is_update_allowed = $this->is_update_allowed( $fixture );
        $permission_check  = $this->permission_service->can_player_enter_result( $is_update_allowed, $request->players );

        if ( $permission_check->is_denied() ) {
            $details = [
                'error'    => true,
                'status'   => $permission_check->get_status(),
                'msg'      => $permission_check->get_message() ?? ( $permission_check->get_error_messages()[0] ?? '' ),
                'err_msgs' => $permission_check->get_error_messages(),
                'err_flds' => $permission_check->get_error_fields(),
                'rubbers'  => [],
            ];
            return new Team_Result_Response( $details );
        }

        $rubber_info = $this->process_rubbers( $fixture, $request );
        if ( ! empty( $rubber_info['has_error'] ) ) {
            $details = [
                'error'    => true,
                'status'   => $rubber_info['status'] ?? 400,
                'msg'      => $rubber_info['error_msgs'][0] ?? '',
                'err_msgs' => $rubber_info['error_msgs'],
                'err_flds' => $rubber_info['error_flds'],
                'rubbers'  => $rubber_info['updated_rubbers'],
            ];
            return new Team_Result_Response( $details );
        }

        $result = $this->finalize_fixture_result( $fixture, $league, $request, $rubber_info['processed_rubbers'] );

        $confirmed = null;
        if ( empty( $fixture->get_confirmed() ) ) {
            $confirmed = 'P'; // Pending.
            $fixture->set_updated_by( $is_update_allowed->user_team );
        }

        if ( ! $fixture->get_date_result_entered() ) {
            $fixture->set_date_result_entered( date( 'Y-m-d H:i:s' ) ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
        }

        $this->assign_approver_to_fixture( $fixture, $is_update_allowed->user_team );

        try {
            $this->update_result( $fixture, $result, $confirmed );
        } catch ( Database_Operation_Exception $e ) {
            $message = $e->getMessage() ?: __( 'Unable to save result', 'racketmanager' );
            return new Team_Result_Response(
                [
                    'error'    => true,
                    'status'   => 500,
                    'msg'      => $message,
                    'err_msgs' => array( $message ),
                    'err_flds' => array(),
                    'rubbers'  => $rubber_info['updated_rubbers'],
                ]
            );
        }

        $this->player_validator->run_fixture_checks( $fixture, $league, $rubber_info['updated_rubbers'], $this->settings_service->get_all_options() );

        $this->event_dispatcher->dispatch( new Fixture_Result_Notification_Requested_Event( (int) $fixture->get_id(), $fixture->get_confirmed() ?: 'P', __( 'Result saved', 'racketmanager' ), '', $this->clock->now() ) );

        return $this->build_team_result_response( $fixture, $rubber_info['updated_rubbers'] );
    }

    /**
     * Process all rubbers for a fixture update.
     *
     * @param Fixture                    $fixture parameter value.
     * @param Team_Result_Update_Request $request parameter value.
     * @return array
     */
    private function process_rubbers( Fixture $fixture, Team_Result_Update_Request $request ): array {
        $dummy_players       = $this->get_dummy_players_for_fixture( $fixture );
        $is_withdrawn        = $this->is_any_team_withdrawn( $fixture );
        $is_cancelled        = 'cancelled' === $request->match_status;
        $processed_rubbers   = [];
        $updated_rubbers     = [];
        $rubber_errors       = [];
        $rubber_error_fields = [];
        $has_error           = false;

        // Reset player validator state per fixture request to avoid mutable leakage.
        $this->player_validator->reset_players_involved();

        foreach ( $request->rubber_ids as $ix => $rubber_id ) {
            try {
                $rubber_result = $this->process_rubber_update( $fixture, $request, (int) $ix, $is_withdrawn, $is_cancelled, $dummy_players );

                $updated_rubbers[ (int) $request->rubber_ids[ $ix ] ] = [
                    'id'         => $rubber_id,
                    'players'    => $rubber_result->players,
                    'homepoints' => $rubber_result->home_points,
                    'awaypoints' => $rubber_result->away_points,
                    'sets'       => $rubber_result->sets,
                    'winner'     => $rubber_result->winner_id,
                ];

                $processed_rubbers[] = (object) [
                    'status'      => $rubber_result->status,
                    'winner_id'   => $rubber_result->winner_id,
                    'home_points' => $rubber_result->home_points,
                    'away_points' => $rubber_result->away_points,
                    'custom'      => $rubber_result->custom,
                ];

            } catch ( Fixture_Validation_Exception $e ) {
                $has_error           = true;
                $rubber_errors       = array_merge( $rubber_errors, $e->get_error_msgs() );
                $rubber_error_fields = array_unique( array_merge( $rubber_error_fields, $e->get_error_flds() ) );
            }
        }

        return [
            'processed_rubbers' => $processed_rubbers,
            'updated_rubbers'   => $updated_rubbers,
            'has_error'         => $has_error,
            'error_msgs'        => $rubber_errors,
            'error_flds'        => $rubber_error_fields,
            'status'            => $has_error ? 400 : 200,
        ];
    }

    /**
     * Finalize fixture result calculation.
     *
     * @param Fixture                    $fixture parameter value.
     * @param League                     $league parameter value.
     * @param Team_Result_Update_Request $request parameter value.
     * @param array                      $processed_rubbers parameter value.
     *
     * @return Result
     */
    private function finalize_fixture_result( Fixture $fixture, League $league, Team_Result_Update_Request $request, array $processed_rubbers ): Result {
        $stats_result = $this->result_calculator->calculate_stats_from_rubbers(
            $processed_rubbers,
            (string) $fixture->get_home_team(),
            (string) $fixture->get_away_team()
        );

        $match_points = $this->result_calculator->calculate_points_from_stats(
            $stats_result,
            $league->get_point_rule(),
            Match_Status_Lookup::code( $request->match_status ),
            (int) $league->num_rubbers
        );

        $custom          = $fixture->get_custom() ?: [];
        $custom['stats'] = $stats_result['stats'];

        $home_team    = $fixture->get_home_team();
        $away_team    = $fixture->get_away_team();
        $home_team_id = null !== $home_team && is_numeric( $home_team ) ? (int) $home_team : ( $home_team ?? 0 );
        $away_team_id = null !== $away_team && is_numeric( $away_team ) ? (int) $away_team : ( $away_team ?? 0 );

        $determined = $this->result_calculator->determine_winner_and_loser(
            $match_points['home_points'],
            $match_points['away_points'],
            $home_team_id,
            $away_team_id,
            Match_Status_Lookup::code( $request->match_status ),
            $custom
        );

        return new Result(
            home_points: $match_points['home_points'],
            away_points: $match_points['away_points'],
            winner_id: isset( $determined['winner_id'] ) && is_numeric( $determined['winner_id'] ) && 0 !== (int) $determined['winner_id'] ? (int) $determined['winner_id'] : null,
            loser_id: isset( $determined['loser_id'] ) && is_numeric( $determined['loser_id'] ) && 0 !== (int) $determined['loser_id'] ? (int) $determined['loser_id'] : null,
            status: Match_Status_Lookup::code( $request->match_status ),
            sets: [], // Team fixture sets are in rubbers.
            custom: $custom
        );
    }

    /**
     * Build the team result response.
     *
     * @param Fixture $fixture parameter value.
     * @param array   $updated_rubbers parameter value.
     * @return Team_Result_Response
     */
    private function build_team_result_response( Fixture $fixture, array $updated_rubbers ): Team_Result_Response {
        $response = new Team_Result_Response(
            [
                'msg'       => __( 'Result saved', 'racketmanager' ),
                'rubbers'   => $updated_rubbers,
                'status'    => 'success',
                'winner_id' => $fixture->get_winner_id(),
                'loser_id'  => $fixture->get_loser_id(),
            ]
        );

        $warnings = $this->handle_player_warnings( $fixture );
        if ( ! empty( $warnings->msg ) ) {
            $response->msg   .= $warnings->msg;
            $response->status = $warnings->status;
        }
        $response->warnings = $warnings->warnings;

        return $response;
    }

    /**
     * Get dummy players for the home and away teams of a fixture.
     *
     * @param Fixture $fixture parameter value.
     * @return array
     */
    private function get_dummy_players_for_fixture( Fixture $fixture ): array {
        $dummy_players = [];
        $opponents     = [ 'home', 'away' ];

        foreach ( $opponents as $opponent ) {
            $team_id = 'home' === $opponent ? (int) $fixture->get_home_team() : (int) $fixture->get_away_team();
            $team    = $this->team_repository->find_by_id( $team_id );
            if ( $team && $team->club_id && $this->registration_service ) {
                $dummy_players[ $opponent ] = $this->registration_service->get_dummy_players( (int) $team->club_id );
            }
        }
        return $dummy_players;
    }

    /**
     * Check if any team in the fixture is withdrawn.
     *
     * @param Fixture $fixture parameter value.
     * @return bool
     */
    private function is_any_team_withdrawn( Fixture $fixture ): bool {
        $league_id = (int) $fixture->get_league_id();
        $season    = (int) $fixture->get_season();

        $home_league_team = $this->league_team_repository->find_by_team_league_and_season( (int) $fixture->get_home_team(), $league_id, $season );
        $away_league_team = $this->league_team_repository->find_by_team_league_and_season( (int) $fixture->get_away_team(), $league_id, $season );

        return ( $home_league_team && $home_league_team->is_withdrawn ) || ( $away_league_team && $away_league_team->is_withdrawn );
    }

    /**
     * Process a single rubber update.
     *
     * @param Fixture                    $fixture parameter value.
     * @param Team_Result_Update_Request $request parameter value.
     * @param int                        $ix parameter value.
     * @param bool                       $is_withdrawn parameter value.
     * @param bool                       $is_cancelled parameter value.
     * @param array                      $dummy_players parameter value.
     * @return object
     * @throws Fixture_Validation_Exception When an error occurs.
     */
    private function process_rubber_update( Fixture $fixture, Team_Result_Update_Request $request, int $ix, bool $is_withdrawn, bool $is_cancelled, array $dummy_players ): object {
        $rubber_id     = (int) $request->rubber_ids[ $ix ];
        $rubber_status = $request->rubber_statuses[ $ix ] ?? null;
        $rubber_type   = $request->rubber_types[ $ix ] ?? null;
        $players       = $request->players[ $ix ] ?? [];
        $sets          = $request->sets[ $ix ] ?? [];

        $rubber_request = new Rubber_Update_Request(
            rubber_id: $rubber_id,
            rubber_type: $rubber_type,
            rubber_number: $ix,
            players: $players,
            sets: $sets,
            rubber_status: $rubber_status,
            is_withdrawn: $is_withdrawn,
            is_cancelled: $is_cancelled
        );

        return $this->rubber_manager->handle_rubber_update( $fixture, $rubber_request, $dummy_players );
    }

    /**
     * Handle result confirmation for a team fixture.
     *
     * @param Fixture                          $fixture parameter value.
     * @param Team_Result_Confirmation_Request $request parameter value.
     *
     * @return Team_Result_Response
     * @throws League_Not_Found_Exception When an error occurs.
     */
    public function handle_team_result_confirmation( Fixture $fixture, Team_Result_Confirmation_Request $request ): Team_Result_Response {
        $validator = new Fixture_Result_Input_Validator();
        $validator->result_confirm( $request->result_confirm, $request->confirm_comments );
        if ( $validator->has_errors() ) {
            return new Team_Result_Response( (array) $validator->get_details() );
        }

        $league      = $this->get_league_for_fixture( $fixture );
        $actioned_by = $this->determine_actioned_by( $request );

        $final_confirmed_status = $request->result_confirm;
        $update_standings       = false;

        $team = $request->result_home ? 'home' : ( $request->result_away ? 'away' : '' );
        if ( $team ) {
            $this->assign_approver_to_fixture( $fixture, $team );
        }

        if ( 'A' === $request->result_confirm ) {
            $result_confirmation = $this->settings_service->get_option( $league->get_competition_type(), 'resultConfirmation', 'manual' );
            if ( 'auto' === $result_confirmation ) {
                $update_standings       = true;
                $final_confirmed_status = 'Y';
            }
        }

        $result = $this->create_result_from_fixture( $fixture );

        try {
            if ( 'Y' === $final_confirmed_status ) {
                $this->confirm_result( $fixture, $actioned_by, $request->confirm_comments, $result );
            } else {
                $this->apply_confirmation_to_fixture(
                    $fixture,
                    new Fixture_Confirmation_Context(
                        status: $final_confirmed_status,
                        actioned_by: $actioned_by,
                        confirm_comments: $request->confirm_comments,
                        result: $result,
                        update_standings: $update_standings,
                        run_checks: 'A' === $request->result_confirm
                    )
                );
            }
        } catch ( Database_Operation_Exception $e ) {
            $message = $e->getMessage() ?: __( 'Unable to save result', 'racketmanager' );
            return new Team_Result_Response(
                [
                    'error'    => true,
                    'status'   => 500,
                    'msg'      => $message,
                    'err_msgs' => [ $message ],
                    'err_flds' => [],
                    'rubbers'  => [],
                ]
            );
        }

        return $this->prepare_confirmation_response( $fixture, $request->result_confirm, $final_confirmed_status, $actioned_by );
    }

    /**
     * Get the league associated with a fixture.
     *
     * @param Fixture $fixture parameter value.
     * @return League
     * @throws League_Not_Found_Exception When an error occurs.
     */
    private function get_league_for_fixture( Fixture $fixture ): League {
        $league_id = $fixture->get_league_id();
        $league    = $league_id ? $this->league_service->get_league( $league_id ) : null;
        if ( ! $league ) {
            throw new League_Not_Found_Exception( Fixture_Message_Lookup::league_not_found_for_fixture( $fixture->get_id() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return $league;
    }

    /**
     * Determine which team actioned the confirmation.
     *
     * @param Team_Result_Confirmation_Request $request parameter value.
     * @return string
     */
    private function determine_actioned_by( Team_Result_Confirmation_Request $request ): string {
        if ( $request->result_home ) {
            return 'home';
        } elseif ( $request->result_away ) {
            return 'away';
        }
        return '';
    }

    /**
     * Create a Result object based on the current fixture data.
     *
     * @param Fixture $fixture parameter value.
     * @return Result
     */
    private function create_result_from_fixture( Fixture $fixture ): Result {
        return new Result(
            home_points: (float) ( $fixture->get_home_points() ?? 0 ),
            away_points: (float) ( $fixture->get_away_points() ?? 0 ),
            status: $fixture->get_status(),
            sets: [],
            custom: $fixture->get_custom() ?: []
        );
    }

    /**
     * Prepare the response after handling result confirmation.
     *
     * @param Fixture $fixture parameter value.
     * @param string  $requested_status parameter value.
     * @param string  $final_status parameter value.
     * @param string  $actioned_by parameter value.
     * @return Team_Result_Response
     */
    private function prepare_confirmation_response( Fixture $fixture, string $requested_status, string $final_status, string $actioned_by ): Team_Result_Response {
        $match_msg = null;
        if ( 'A' === $requested_status ) {
            $match_msg = __( 'Result Approved', 'racketmanager' );
        } elseif ( 'C' === $requested_status ) {
            $match_msg = __( 'Result Challenged', 'racketmanager' );
        }

        // Handle notifications (via domain event).
        $this->event_dispatcher->dispatch( new Fixture_Result_Notification_Requested_Event( (int) $fixture->get_id(), $final_status, $match_msg ?: '', $actioned_by, $this->clock->now() ) );

        $response = new Team_Result_Response(
            [
                'msg'     => $match_msg,
                'rubbers' => [],
                'status'  => 'success',
            ]
        );

        $warnings = $this->handle_player_warnings( $fixture );
        if ( ! empty( $warnings->msg ) ) {
            $response->msg   .= $warnings->msg;
            $response->status = $warnings->status;
        }
        $response->warnings = $warnings->warnings;

        return $response;
    }

    /**
     * Function to check and return any player warnings for a match
     *
     * @param Fixture $fixture parameter value.
     * @return Player_Warnings_Response
     */
    private function handle_player_warnings( Fixture $fixture ): Player_Warnings_Response {
        $fixture_id = $fixture->get_id();
        if ( ! $fixture_id || ! $this->results_checker_repository->has_results_check( $fixture_id ) ) {
            return new Player_Warnings_Response( '', null, [] );
        }

        $player_warnings = [];
        $warning_match   = [];
        $warning_player  = false;

        $result_warnings = $this->results_checker_repository->find_by_fixture_id( $fixture_id );

        foreach ( $result_warnings as $warning ) {
            if ( $warning->rubber_id ) {
                $ref = $this->get_player_warning_reference( $fixture, $warning );
                if ( $ref ) {
                    $player_warnings[ $ref ] = $warning->description;
                    $warning_player          = true;
                }
            } else {
                $warning_match[] = $warning->description;
            }
        }

        $msg = $this->build_player_warnings_message( $warning_player, $warning_match );

        return new Player_Warnings_Response( $msg, 'warning', $player_warnings );
    }

    /**
     * Build the warning message for player warnings.
     *
     * @param bool  $has_player_warnings parameter value.
     * @param array $match_warnings parameter value.
     * @return string
     */
    private function build_player_warnings_message( bool $has_player_warnings, array $match_warnings ): string {
        $msg = '';
        if ( $has_player_warnings ) {
            $msg .= '<br>' . __( 'Match has player warnings', 'racketmanager' );
        }
        foreach ( $match_warnings as $warning ) {
            $msg .= '<br>' . $warning;
        }
        return $msg;
    }

    /**
     * Get the player warning reference for a specific warning.
     *
     * @param Fixture $fixture parameter value.
     * @param object  $warning parameter value.
     * @return string|null
     */
    private function get_player_warning_reference( Fixture $fixture, object $warning ): ?string {
        $rubber = $this->rubber_repository->find_by_id( (int) $warning->rubber_id );
        if ( ! $rubber ) {
            return null;
        }

        $team          = ( (int) $warning->team_id === (int) $fixture->get_home_team() ) ? 'home' : 'away';
        $player_number = ( (int) $warning->player_id === (int) $rubber->players[ $team ]['1']->id ) ? 1 : 2;

        return 'players_' . $rubber->rubber_number . '_' . $team . '_' . $player_number;
    }

    /**
     * Update a fixture with a new result.
     *
     * @param Fixture     $fixture The fixture to update.
     * @param Result      $result The new result.
     * @param string|null $confirmed Confirmation status ('Y', 'N', or null).
     * @return Fixture_Update_Response
     */
    public function update_result( Fixture $fixture, Result $result, ?string $confirmed = null ): Fixture_Update_Response {
        $this->result_service->apply_to_fixture( $fixture, $result, $confirmed );

        $outcomes = [ Fixture_Update_Status::SAVED ];

        $league_id = $fixture->get_league_id();
        if ( ! $league_id ) {
            return new Fixture_Update_Response( $outcomes );
        }

        $league = $this->league_repository->find_by_id( $league_id );
        if ( ! $league ) {
            return new Fixture_Update_Response( $outcomes );
        }

        if ( 'Y' === $fixture->get_confirmed() ) {
            $finalization_outcomes = $this->finalization_service->finalize( $fixture, $league, $result, true );
            $outcomes              = array_merge( $outcomes, $finalization_outcomes );
        }

        return new Fixture_Update_Response( $outcomes );
    }

    /**
     * Update a batch of match results and refresh the league table.
     *
     * @param League       $league Parameter value.
     * @param array        $matches Parameter value.
     * @param array        $home_points Parameter value.
     * @param array        $away_points Parameter value.
     * @param array        $custom Parameter value.
     * @param string       $season Parameter value.
     * @param false|string $final_round Parameter value.
     * @param string       $confirmed Parameter value.
     * @throws Database_Operation_Exception When an error occurs.
     */
    public function update_match_results(
        League $league,
        array $matches,
        array $home_points,
        array $away_points,
        array $custom,
        string $season,
        false|string $final_round = false,
        string $confirmed = 'Y'
    ): int {
        if ( empty( $matches ) ) {
            return 0;
        }
        $standings_service = $final_round ? null : $this->standings_service;
        $num_matches       = 0;
        $failed_exception  = null;
        try {
            foreach ( $matches as $match_id ) {
                $c           = $custom[ $match_id ] ?? array();
                $points_home = isset( $home_points[ $match_id ] ) ? floatval( $home_points[ $match_id ] ) : null;
                $points_away = isset( $away_points[ $match_id ] ) ? floatval( $away_points[ $match_id ] ) : null;

                $fixture = $this->fixture_repository->find_by_id( (int) $match_id );
                if ( $fixture ) {
                    $fixture_custom = $fixture->get_custom() ?? array();
                    $result_data    = [
                        'home_points' => $points_home,
                        'away_points' => $points_away,
                        'status'      => $fixture->get_status(),
                        'custom'      => $c,
                        'sets'        => $c['sets'] ?? ( $fixture_custom['sets'] ?? array() ),
                    ];
                    $result         = Result_Factory::from_array( $result_data, $fixture->get_home_team(), $fixture->get_away_team() );

                    try {
                        if ( 'Y' === $confirmed ) {
                            $this->confirm_result( $fixture, '', null, $result );
                        } else {
                            $this->update_result( $fixture, $result, $confirmed );
                        }
                        ++$num_matches;
                    } catch ( Database_Operation_Exception $e ) {
                        $failed_exception = $e;
                        break;
                    }
                }
            }
        } finally {
            if ( $num_matches > 0 && $standings_service ) {
                $standings_service->update_standings( $league, $season );
            }
        }

        if ( $failed_exception ) {
            throw new Database_Operation_Exception( $failed_exception->getMessage(), (int) $failed_exception->getCode(), $failed_exception, $num_matches ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        return $num_matches;
    }

    /**
     * Reset the result of a fixture.
     *
     * @param Fixture $fixture parameter value.
     *
     * @return Fixture_Reset_Response
     * @throws League_Not_Found_Exception When an error occurs.
     */
    public function reset_result( Fixture $fixture ): Fixture_Reset_Response {
        $league_id = $fixture->get_league_id();
        try {
            $league = $league_id ? $this->league_service->get_league( $league_id ) : null;
        } catch ( League_Not_Found_Exception ) {
            $league = null;
        }
        $fixture->reset_result();

        $rubbers = $this->rubber_repository->find_by_fixture_id( (int) $fixture->get_id() );
        $fixture->reset_rubber_results( $rubbers );

        // Persist the reset state.
        $empty_result = new Result(
            home_points: 0.0,
            away_points: 0.0,
            status: null,
            sets: [],
            custom: []
        );
        $this->result_service->apply_to_fixture( $fixture, $empty_result );

        if ( $league && $league->is_championship ) {
            $stage = Stage::from_league( $league );
            $this->progression_service->reset_progression( $stage, $fixture, $league );
        } elseif ( $league ) {
            $this->standings_service->update_standings( $league, (string) $fixture->get_season() );
        }

        // Trigger reporting even on reset? Usually no, but we might need to notify external systems.
        // For now we follow existing logic.

        $status = ( $league && $league->is_championship )
            ? Fixture_Reset_Status::SUCCESS_KNOCKOUT_RESET
            : Fixture_Reset_Status::SUCCESS_DIVISION_RESET;

        return new Fixture_Reset_Response( (int) $fixture->get_id(), $status );
    }

    /**
     * Apply confirmation status and comments to a fixture.
     *
     * @param Fixture                      $fixture parameter value.
     * @param Fixture_Confirmation_Context $context parameter value.
     * @return Fixture_Update_Response
     * @throws League_Not_Found_Exception When an error occurs.
     */
    private function apply_confirmation_to_fixture( Fixture $fixture, Fixture_Confirmation_Context $context ): Fixture_Update_Response {
        $fixture->confirm_result( $context->status, 'Y' === $context->status ? current_time( 'mysql' ) : null );

        $comments = $fixture->get_comments();
        if ( ! is_array( $comments ) ) {
            $comments = [];
        }

        if ( $context->actioned_by ) {
            $comments[ $context->actioned_by . '_confirm' ] = $context->confirm_comments;
        } else {
            $comments['confirm'] = $context->confirm_comments;
        }
        $fixture->set_comments( $comments );

        if ( $context->update_standings ) {
            $response = $this->update_result( $fixture, $context->result, $context->status );
        } else {
            $this->result_service->apply_to_fixture( $fixture, $context->result, $context->status );
            $response = new Fixture_Update_Response( [ Fixture_Update_Status::SAVED ] );
        }

        if ( $context->run_checks ) {
            $league_id = $fixture->get_league_id();
            $league    = $league_id ? $this->league_service->get_league( $league_id ) : null;
            if ( $league ) {
                $options = $this->settings_service->get_all_options();
                $this->player_validator->run_fixture_checks( $fixture, $league, $this->rubber_repository->find_by_fixture_id( (int) $fixture->get_id() ), $options );
            }
        }

        if ( 'Y' === $fixture->get_confirmed() ) {
            $this->ensure_maintenance_service();
            $this->fixture_maintenance_service->delete_result_report( (int) $fixture->get_id() );
            $report_data = $this->result_reporting_service->report_result( $fixture );
            if ( $report_data ) {
                $this->fixture_maintenance_service->save_result_report( (int) $fixture->get_id(), $report_data );
            }
        }

        return $response;
    }

    /**
     * Confirm a fixture result.
     *
     * @param Fixture     $fixture parameter value.
     * @param string      $actioned_by parameter value.
     * @param string|null $confirm_comments parameter value.
     * @param Result|null $result Optional result to apply.
     * @return Fixture_Update_Response
     * @throws League_Not_Found_Exception When an error occurs.
     */
    public function confirm_result( Fixture $fixture, string $actioned_by = '', ?string $confirm_comments = null, ?Result $result = null ): Fixture_Update_Response {
        if ( ! $result ) {
            $result = new Result(
                home_points: (float) ( $fixture->get_home_points() ?? 0 ),
                away_points: (float) ( $fixture->get_away_points() ?? 0 ),
                status: $fixture->get_status(),
                sets: [],
                custom: $fixture->get_custom() ?: []
            );
        }

        return $this->apply_confirmation_to_fixture(
            $fixture,
            new Fixture_Confirmation_Context(
                status: 'Y',
                actioned_by: $actioned_by,
                confirm_comments: $confirm_comments,
                result: $result,
                update_standings: true,
                run_checks: true
            )
        );
    }

    /**
     * Assign the current user as the approver for the fixture if not already set.
     *
     * @param Fixture $fixture parameter value.
     * @param string  $team 'home' or 'away'.
     */
    private function assign_approver_to_fixture( Fixture $fixture, string $team ): void {
        if ( 'home' !== $team && 'away' !== $team ) {
            return;
        }

        $current_user_id = get_current_user_id();
        if ( ! $current_user_id ) {
            return;
        }

        if ( 'home' === $team && ! $fixture->get_home_approver() ) {
            $fixture->set_home_approver( (int) $current_user_id );
        } elseif ( 'away' === $team && ! $fixture->get_away_approver() ) {
            $fixture->set_away_approver( (int) $current_user_id );
        }
    }

    /**
     * Check if the current user is allowed to update a fixture.
     *
     * @param Fixture $fixture parameter value.
     * @return object
     */
    public function is_update_allowed( Fixture $fixture ): object {
        return $this->permission_service->is_update_allowed( $fixture );
    }

    /**
     * Update aggregate result for a multi-leg tie.
     *
     * @param Fixture $fixture parameter value.
     * @return Fixture_Update_Response
     */
    public function update_result_tie( Fixture $fixture ): Fixture_Update_Response {
        $linked_fixture = $this->validate_tie_update( $fixture );
        if ( ! $linked_fixture ) {
            return new Fixture_Update_Response( [] );
        }

        $this->result_calculator->calculate_and_apply_aggregate_result( $fixture, $linked_fixture );

        $this->fixture_repository->save( $fixture );

        return new Fixture_Update_Response( [ Fixture_Update_Status::TIE_UPDATED ] );
    }

    /**
     * Validate if a tie update is possible.
     *
     * @param Fixture $fixture parameter value.
     * @return Fixture|null
     */
    private function validate_tie_update( Fixture $fixture ): ?Fixture {
        if ( ! $fixture->get_linked_fixture() ) {
            return null;
        }

        $linked_fixture = $this->fixture_repository->find_by_id( $fixture->get_linked_fixture() );
        if ( ! Championship_Tie_Policy::can_calculate_tie( $fixture, $linked_fixture ) ) {
            return null;
        }

        return $linked_fixture;
    }

    /**
     * Apply penalty points to a team's result in a fixture.
     *
     * @param Fixture $fixture parameter value.
     * @param string  $team_ref 'home' or 'away'.
     * @param int     $penalty parameter value.
     * @return Fixture_Update_Response
     */
    public function apply_penalty( Fixture $fixture, string $team_ref, int $penalty ): Fixture_Update_Response {
        $points = $fixture->apply_penalty( $team_ref, $penalty );

        $this->result_calculator->determine_and_apply_winner_and_loser(
            $fixture,
            $points['home'],
            $points['away'],
            $fixture->get_status(),
            $fixture->get_custom() ?? []
        );

        $this->fixture_repository->save( $fixture );

        $outcomes = [ Fixture_Update_Status::PENALTY_APPLIED ];

        if ( 2 === $fixture->get_leg() ) {
            $tie_response = $this->update_result_tie( $fixture );
            $outcomes     = array_merge( $outcomes, $tie_response->outcomes );
        }

        return new Fixture_Update_Response( $outcomes );
    }
}
