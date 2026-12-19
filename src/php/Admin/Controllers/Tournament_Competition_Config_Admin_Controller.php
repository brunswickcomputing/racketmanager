<?php
declare( strict_types=1 );
/**
 * Tournament competition config admin controller
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Exception;
use Racketmanager\Admin\View_Models\Tournament_Competition_Config_Page_View_Model;
use Racketmanager\Infrastructure\Wordpress\Messages\Point_Format_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Sport_Lookup;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Updated_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Config_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Presentation\Presenters\Competition_Error_Presenter;
use stdClass;

/**
 * Tournament Competition Config Admin Controller.
 */
final readonly class Tournament_Competition_Config_Admin_Controller {

    /**
     * @param Tournament_Lookup_Interface  $tournament_lookup Tournament lookup port.
     * @param Competition_Config_Interface $competition_service Competition service.
     * @param Club_Query_Service_Interface $club_service Club service.
     * @param Action_Guard_Interface       $action_guard Action guard.
     * @param Http_Request_Interface       $request Request.
     * @param Sport_Lookup                 $sport_lookup Sport lookup.
     * @param Point_Format_Lookup          $point_format_lookup Point format lookup.
     */
    public function __construct(
        private Tournament_Lookup_Interface $tournament_lookup,
        private Competition_Config_Interface $competition_service,
        private Club_Query_Service_Interface $club_service,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
        private Sport_Lookup $sport_lookup,
        private Point_Format_Lookup $point_format_lookup,
    ) {
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.Missing -- thrown inside try and caught.
    /**
     * Handle the display of the tournament competition config page.
     *
     * @return array{view_model?:Tournament_Competition_Config_Page_View_Model, message?:string, message_type?:bool|string, redirect?:string}
     */
    public function handle(): array {
        $result = array();

        try {
            $this->action_guard->assert_capability( 'edit_leagues' );

            $query          = $this->request->query();
            $post           = $this->request->post();
            $competition_id = isset( $query['competition_id'] ) ? intval( $query['competition_id'] ) : null;
            if ( ! $competition_id ) {
                throw new Competition_Not_Found_Exception( __( 'Competition not specified', 'racketmanager' ) );
            }

            $competition = $this->competition_service->get_by_id( $competition_id );

            $tournament_id = isset( $query['tournament'] ) ? intval( $query['tournament'] ) : null;
            $tournament    = null;
            if ( $tournament_id ) {
                $tournament = $this->tournament_lookup->get_tournament( $tournament_id );
            }

            if ( isset( $post['updateCompetitionConfig'] ) ) {
                $result = $this->handle_update( $competition, $post );
                if ( isset( $result['redirect'] ) ) {
                    return $result;
                }
            }

            $result['view_model'] = $this->build_view_model( $competition, $tournament, $query );

        } catch ( Exception $e ) {
            $result = array(
                'message'      => $e->getMessage(),
                'message_type' => true,
            );
        }

        return $result;
    }
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.Missing

    /**
     * Maps a validation exception to display text at the admin boundary.
     *
     * @param Validation_Failed_Exception $e Exception.
     * @return string
     */
    private function validation_message( Validation_Failed_Exception $e ): string {
        if ( empty( $e->codes ) ) {
            return $e->getMessage();
        }
        $field = array_key_first( $e->codes );

        return Competition_Error_Presenter::message( $e->codes[ $field ], $e->contexts[ $field ] ?? array() );
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.Missing -- thrown inside try and caught.
    /**
     * Handle the update of the competition config.
     *
     * @param object               $competition Competition.
     * @param array<string, mixed> $post Posted form data.
     * @return array{message?:string, message_type?:bool|string, redirect?:string, view_model?:Tournament_Competition_Config_Page_View_Model}
     */
    private function handle_update( object $competition, array $post ): array {
        try {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_manage-competition-config', 'edit_leagues' );

            $competition_id_passed = isset( $post['competition_id'] ) ? intval( $post['competition_id'] ) : null;
            if ( $competition_id_passed !== $competition->id ) {
                throw new Invalid_Argument_Exception( __( 'Competition mismatch', 'racketmanager' ) );
            }

            $config  = $this->get_config_input( $post );
            $updates = $this->competition_service->amend_details( $competition->id, $config );

            if ( $updates ) {
                $result = array(
                    'message'      => __( 'Competition updated', 'racketmanager' ),
                    'message_type' => 'success',
                    'redirect'     => add_query_arg(
                        array(
                            'message'      => rawurlencode( __( 'Competition updated', 'racketmanager' ) ),
                            'message_type' => 'success',
                        )
                    ),
                );
            } else {
                $result = array(
                    'message'      => __( 'No updates', 'racketmanager' ),
                    'message_type' => 'warning',
                );
            }
        } catch ( Competition_Not_Updated_Exception $e ) {
            $result = array(
                'message'      => $e->getMessage(),
                'message_type' => 'warning',
            );
        } catch ( Validation_Failed_Exception $e ) {
            $result = array(
                'message'      => $this->validation_message( $e ),
                'message_type' => true,
            );
        } catch ( Exception $e ) {
            $result = array(
                'message'      => $e->getMessage(),
                'message_type' => true,
            );
        }

        return $result;
    }
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.Missing

    /**
     * Get config input from POST.
     *
     * @param array<string, mixed> $post Posted form data.
     * @return stdClass
     */
    private function get_config_input( array $post ): stdClass {
        $config = new stdClass();

        // General settings.
        $config->name             = $this->get_text_input( $post, 'competition_title' );
        $config->sport            = $this->get_text_input( $post, 'sport' );
        $config->type             = $this->get_text_input( $post, 'type' );
        $config->mode             = $this->get_text_input( $post, 'mode' );
        $config->entry_type       = $this->get_text_input( $post, 'entry_type' );
        $config->age_group        = $this->get_text_input( $post, 'age_group' );
        $config->competition_code = $this->get_text_input( $post, 'competition_code' );
        $config->grade            = $this->get_text_input( $post, 'grade' );
        $config->max_teams        = $this->get_int_input( $post, 'max_teams' );
        $config->num_entries      = $this->get_int_input( $post, 'num_entries' );
        $config->teams_per_club   = $this->get_int_input( $post, 'teams_per_club' );
        $config->teams_prom_relg  = $this->get_int_input( $post, 'teams_prom_relg' );
        $config->lowest_promotion = $this->get_int_input( $post, 'lowest_promotion' );
        $config->teams_per_league = $this->get_int_input( $post, 'teams_per_league' );
        $config->max_leagues      = $this->get_int_input( $post, 'max_leagues' );

        // Flags.
        $config->is_championship           = $this->get_bool_input( $post, 'is_championship' );
        $config->is_prom_relg              = $this->get_bool_input( $post, 'is_prom_relg' );
        $config->is_ratings                = $this->get_bool_input( $post, 'is_ratings' );
        $config->is_invitations            = $this->get_bool_input( $post, 'is_invitations' );
        $config->is_online_entries         = $this->get_bool_input( $post, 'is_online_entries' );
        $config->is_registration_allowed   = $this->get_bool_input( $post, 'is_registration_allowed' );
        $config->is_manual_entry           = $this->get_bool_input( $post, 'is_manual_entry' );
        $config->is_fees                   = $this->get_bool_input( $post, 'is_fees' );
        $config->is_invoice_send_enabled   = $this->get_bool_input( $post, 'is_invoice_send_enabled' );
        $config->is_public                 = $this->get_bool_input( $post, 'is_public' );
        $config->is_hidden                 = $this->get_bool_input( $post, 'is_hidden' );
        $config->is_player_entry           = $this->get_bool_input( $post, 'is_player_entry' );
        $config->is_player_registration    = $this->get_bool_input( $post, 'is_player_registration' );
        $config->is_consolation            = $this->get_bool_input( $post, 'is_consolation' );
        $config->is_points_carried_forward = $this->get_bool_input( $post, 'is_points_carried_forward' );
        $config->is_multiple_groups_entry  = $this->get_bool_input( $post, 'is_multiple_groups_entry' );
        $config->is_external_id_required   = $this->get_bool_input( $post, 'is_external_id_required' );
        $config->is_bonus_points_allowed   = $this->get_bool_input( $post, 'is_bonus_points_allowed' );
        $config->is_team_ranking           = $this->get_bool_input( $post, 'is_team_ranking' );

        $config->rules = $this->get_text_input( $post, 'rules' );

        // Points.
        $config->point_for_win                   = $this->get_float_input( $post, 'point_for_win' );
        $config->point_for_draw                  = $this->get_float_input( $post, 'point_for_draw' );
        $config->point_for_loss                  = $this->get_float_input( $post, 'point_for_loss' );
        $config->point_for_overtime_win          = $this->get_float_input( $post, 'point_for_overtime_win' );
        $config->point_for_overtime_loss         = $this->get_float_input( $post, 'point_for_overtime_loss' );
        $config->rubber_point_for_win            = $this->get_float_input( $post, 'rubber_point_for_win' );
        $config->rubber_point_for_draw           = $this->get_float_input( $post, 'rubber_point_for_draw' );
        $config->rubber_point_for_loss           = $this->get_float_input( $post, 'rubber_point_for_loss' );
        $config->set_point_for_win               = $this->get_float_input( $post, 'set_point_for_win' );
        $config->set_point_for_draw              = $this->get_float_input( $post, 'set_point_for_draw' );
        $config->set_point_for_loss              = $this->get_float_input( $post, 'set_point_for_loss' );
        $config->game_point_for_win              = $this->get_float_input( $post, 'game_point_for_win' );
        $config->game_point_for_draw             = $this->get_float_input( $post, 'game_point_for_draw' );
        $config->game_point_for_loss             = $this->get_float_input( $post, 'game_point_for_loss' );
        $config->points_per_match_won            = $this->get_float_input( $post, 'points_per_match_won' );
        $config->points_per_rubber_won           = $this->get_float_input( $post, 'points_per_rubber_won' );
        $config->points_per_set_won              = $this->get_float_input( $post, 'points_per_set_won' );
        $config->points_per_game_won             = $this->get_float_input( $post, 'points_per_game_won' );
        $config->points_deducted_per_match_lost  = $this->get_float_input( $post, 'points_deducted_per_match_lost' );
        $config->points_deducted_per_rubber_lost = $this->get_float_input( $post, 'points_deducted_per_rubber_lost' );
        $config->points_deducted_per_set_lost    = $this->get_float_input( $post, 'points_deducted_per_set_lost' );
        $config->points_deducted_per_game_lost   = $this->get_float_input( $post, 'points_deducted_per_game_lost' );

        // Fees.
        $config->fee_description = $this->get_text_input( $post, 'fee_description' );
        $config->fee             = $this->get_float_input( $post, 'fee' );
        $config->fee_player      = $this->get_float_input( $post, 'fee_player' );

        // Ratings.
        $config->wtn_min = $this->get_float_input( $post, 'wtn_min' );
        $config->wtn_max = $this->get_float_input( $post, 'wtn_max' );

        // Matches.
        $config->scoring                  = $this->get_text_input( $post, 'scoring' );
        $config->num_sets                 = $this->get_int_input( $post, 'num_sets' );
        $config->num_rubbers              = $this->get_int_input( $post, 'num_rubbers' );
        $config->reverse_rubbers          = $this->get_bool_input( $post, 'reverse_rubbers' );
        $config->fixed_match_dates        = $this->get_bool_input( $post, 'fixed_match_dates' );
        $config->home_away                = $this->get_bool_input( $post, 'home_away' );
        $config->round_length             = $this->get_int_input( $post, 'round_length' );
        $config->home_away_diff           = $this->get_int_input( $post, 'home_away_diff' );
        $config->filler_weeks             = $this->get_int_input( $post, 'filler_weeks' );
        $config->match_day_restriction    = $this->get_bool_input( $post, 'match_day_restriction' );
        $config->match_day_weekends       = $this->get_bool_input( $post, 'match_day_weekends' );
        $config->match_days_allowed       = $this->get_array_input( $post, 'match_days_allowed' );
        $config->default_match_start_time = $this->get_text_input( $post, 'default_match_start_time' );

        $config->start_time = [
            'weekday' => [
                'min' => $this->get_text_input( $post, 'min_start_time_weekday' ),
                'max' => $this->get_text_input( $post, 'max_start_time_weekday' ),
            ],
            'weekend' => [
                'min' => $this->get_text_input( $post, 'min_start_time_weekend' ),
                'max' => $this->get_text_input( $post, 'max_start_time_weekend' ),
            ],
        ];

        $config->point_format         = $this->get_text_input( $post, 'point_format' );
        $config->point_2_format       = $this->get_text_input( $post, 'point_2_format' );
        $config->num_matches_per_page = $this->get_int_input( $post, 'num_matches_per_page' );
        $config->standings            = $this->get_array_input( $post, 'standings' );
        $config->team_ranking         = $this->get_text_input( $post, 'team_ranking' );
        $config->point_rule           = $this->get_text_input( $post, 'point_rule' );
        $config->num_courts_available = $this->get_array_input( $post, 'num_courts_available' );

        return $config;
    }

    /**
     * Get text input from POST.
     *
     * @param array<string, mixed> $post Posted form data.
     * @param string               $key Key.
     * @return string|null
     */
    private function get_text_input( array $post, string $key ): ?string {
        return isset( $post[ $key ] ) ? sanitize_text_field( wp_unslash( $post[ $key ] ) ) : null;
    }

    /**
     * Get int input from POST.
     *
     * @param array<string, mixed> $post Posted form data.
     * @param string               $key Key.
     * @return int|null
     */
    private function get_int_input( array $post, string $key ): ?int {
        return isset( $post[ $key ] ) ? intval( $post[ $key ] ) : null;
    }

    /**
     * Get bool input from POST.
     *
     * @param array<string, mixed> $post Posted form data.
     * @param string               $key Key.
     * @return bool|null
     */
    private function get_bool_input( array $post, string $key ): ?bool {
        return isset( $post[ $key ] ) ? filter_var( wp_unslash( $post[ $key ] ), FILTER_VALIDATE_BOOLEAN ) : null;
    }

    /**
     * Get float input from POST.
     *
     * @param array<string, mixed> $post Posted form data.
     * @param string               $key Key.
     * @return float|null
     */
    private function get_float_input( array $post, string $key ): ?float {
        return isset( $post[ $key ] ) ? floatval( $post[ $key ] ) : null;
    }

    /**
     * Get array input from POST.
     *
     * @param array<string, mixed> $post Posted form data.
     * @param string               $key Key.
     * @return array|null
     */
    private function get_array_input( array $post, string $key ): ?array {
        return isset( $post[ $key ] ) && is_array( $post[ $key ] ) ? array_map( 'intval', $post[ $key ] ) : null;
    }

    /**
     * Build view model.
     *
     * @param Competition          $competition Competition.
     * @param Tournament|null      $tournament Tournament.
     * @param array<string, mixed> $query Query parameters.
     *
     * @return Tournament_Competition_Config_Page_View_Model
     */
    private function build_view_model( Competition $competition, ?Tournament $tournament, array $query ): Tournament_Competition_Config_Page_View_Model {
        $tab               = isset( $query['tab'] ) ? sanitize_text_field( wp_unslash( $query['tab'] ) ) : 'general';
        $rules_options     = $this->competition_service->get_rules_options( $competition->get_type() );
        $clubs             = $this->club_service->get_clubs( array( 'type' => 'affiliated' ) );
        $events            = $this->competition_service->get_events_for_competition( $competition->get_id() );
        $config            = (object) $competition->get_settings();
        $config->type      = $competition->get_type();
        $config->age_group = $competition->age_group ?? null;
        $title             = $competition->name ?? '';

        return new Tournament_Competition_Config_Page_View_Model(
            $competition,
            $tournament,
            $rules_options,
            $clubs,
            $events,
            sports: $this->sport_lookup->all(),
            point_formats: $this->point_format_lookup->all(),
            tab: $tab,
            config: $config,
            title: $title,
        );
    }
}
