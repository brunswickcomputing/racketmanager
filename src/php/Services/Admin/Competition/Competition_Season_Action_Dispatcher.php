<?php
/**
 * Competition season action dispatcher
 *
 * @package RacketManager
 * @subpackage Services/Admin/Competition
 */

declare( strict_types=1 );

namespace Racketmanager\Services\Admin\Competition;

use Racketmanager\Application\Admin\Ports\Competition_Season_Action_Dispatcher_Interface;
use InvalidArgumentException;
use Racketmanager\Application\Admin\Commands\Add_Competition_Season_Command;
use Racketmanager\Application\Admin\Commands\Competition_Season_Handler;
use Racketmanager\Application\Admin\Commands\Edit_Competition_Season_Command;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Services\Admin\Admin_Command_Input as Input;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Competition\Competition_Season_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Finance_Service;
use stdClass;
use Throwable;

/**
 * Handles competition season mutations (add season to competition, modify competition season).
 */
final readonly class Competition_Season_Action_Dispatcher implements Competition_Season_Action_Dispatcher_Interface {

    /**
     * Creates a handler instance with the required domain services and collaborators.
     *
     * @param Competition_Service        $competition_service Service for competition operations.
     * @param Finance_Service            $finance_service Service for finance operations.
     * @param Action_Guard_Interface     $action_guard Guard used to authorize or validate actions.
     * @param Competition_Season_Service $competition_season_service Service for competition season operations.
     * @param Event_Repository_Interface $event_repository Repository for event persistence and retrieval.
     * @param Competition_Season_Handler $commands Handler for competition season commands.
     *
     * @return void
     */
    public function __construct(
        Competition_Service $competition_service,
        Finance_Service $finance_service,
        private Action_Guard_Interface $action_guard,
        Competition_Season_Service $competition_season_service,
        Event_Repository_Interface $event_repository,
        private Competition_Season_Handler $commands,
    ) {
    }

    /**
     * Handles season-related form actions and returns the resulting action state.
     *
     * @param array $query Query parameters for the current request.
     * @param array $post Posted form data used to determine the requested action.
     *
     * @return Action_Result_DTO Result of the add or edit season action, or an empty result when no action is requested.
     *
     * @throws Throwable When delegated season handling fails.
     */
    public function handle( array $query, array $post ): Action_Result_DTO {
        if ( isset( $post['addSeason'] ) ) {
            return $this->handle_add_season( $query, $post );
        }

        if ( isset( $post['editSeason'] ) ) {
            return $this->handle_edit_season( $query, $post );
        }

        return new Action_Result_DTO();
    }

    /**
     * Handles an add-season request for a competition.
     *
     * Validates access, reads and sanitises request data, returns an error result for known validation failures, and dispatches the add-season command.
     *
     * @param array<string, mixed> $query Query parameters used as fallback input values.
     * @param array<string, mixed> $post Posted form data for the season creation request.
     *
     * @return Action_Result_DTO Result of the add-season action.
     * @throws Throwable If an uncaught dependency error occurs while preparing or handling the command.
     */
    private function handle_add_season( array $query, array $post ): Action_Result_DTO {
        $form_data = $this->sanitize_form_data( $post );

        try {
            $this->action_guard->assert_allowed(
                'racketmanager_nonce',
                'racketmanager_add-season',
                'edit_seasons'
            );
        } catch ( Invalid_Status_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'errors'    => array( 'general' => $e->getMessage() ),
                    'form_data' => $form_data,
                ),
            );
        }

        try {
            $competition_id = Input::integer( $post, 'competition_id' ) ?? Input::integer( $query, 'competition_id' );
            $season         = Input::text( $post, 'season' ) ?? Input::text( $query, 'season' );

            $current_season = $this->get_season_input( strval( $season ), $post );

            $command = new Add_Competition_Season_Command(
                competition_id: $competition_id,
                season: $season,
                season_data: (array) $current_season,
                form_data: $form_data,
            );
        } catch ( InvalidArgumentException $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'errors'    => array( 'general' => $e->getMessage() ),
                    'form_data' => $form_data,
                ),
            );
        }

        return $this->commands->handle_add_season( $command );
    }

    /**
     * Handles an edit-season request for a competition.
     *
     * Validates the current admin action, extracts and sanitises request data, builds the edit-season command,
     * and returns an error result instead of throwing when validation or argument parsing fails.
     *
     * @param array $query Query parameters used as fallbacks for missing post values.
     * @param array $post Posted form data for the season edit request.
     *
     * @return Action_Result_DTO Result of the edit operation or an error result when validation fails.
     * @throws Throwable If the command handler or any uncaught dependency call fails.
     */
    private function handle_edit_season( array $query, array $post ): Action_Result_DTO {
        $form_data = $this->sanitize_form_data( $post );

        try {
            $this->action_guard->assert_allowed(
                'racketmanager_nonce',
                'racketmanager_manage-season',
                'edit_seasons'
            );
        } catch ( Invalid_Status_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'errors'    => array( 'general' => $e->getMessage() ),
                    'form_data' => $form_data,
                ),
            );
        }

        try {
            $competition_id = Input::integer( $post, 'competition_id' ) ?? Input::integer( $query, 'competition_id' );
            $season         = Input::text( $post, 'season' ) ?? Input::text( $query, 'season' );

            $current_season = $this->get_season_input( strval( $season ), $post );

            $command = new Edit_Competition_Season_Command(
                competition_id: $competition_id,
                season: $season,
                season_data: (array) $current_season,
                form_data: $form_data,
            );
        } catch ( InvalidArgumentException $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'errors'    => array( 'general' => $e->getMessage() ),
                    'form_data' => $form_data,
                ),
            );
        }

        return $this->commands->handle_edit_season( $command );
    }

    /**
     * Builds a sanitised season input object from submitted post data.
     *
     * @param string              $season Season name to assign to the input object.
     * @param array<string,mixed> $post Submitted post data containing season settings.
     *
     * @return stdClass Sanitized season input object.
     */
    private function get_season_input( string $season, array $post ): stdClass {
        $current_season                    = new stdClass();
        $current_season->name              = $season;
        $current_season->venue             = isset( $post['venue'] ) ? intval( $post['venue'] ) : null;
        $current_season->date_end          = isset( $post['dateEnd'] ) ? sanitize_text_field( wp_unslash( strval( $post['dateEnd'] ) ) ) : null;
        $current_season->date_open         = isset( $post['dateOpen'] ) ? sanitize_text_field( wp_unslash( strval( $post['dateOpen'] ) ) ) : null;
        $current_season->date_closing      = isset( $post['dateClose'] ) ? sanitize_text_field( wp_unslash( strval( $post['dateClose'] ) ) ) : null;
        $current_season->date_start        = isset( $post['dateStart'] ) ? sanitize_text_field( wp_unslash( strval( $post['dateStart'] ) ) ) : null;
        $current_season->competition_code  = isset( $post['competition_code'] ) ? sanitize_text_field( wp_unslash( strval( $post['competition_code'] ) ) ) : null;
        $current_season->fixed_match_dates = isset( $post['fixedMatchDates'] ) && 'true' === $post['fixedMatchDates'];
        $current_season->home_away         = isset( $post['homeAway'] ) && 'true' === $post['homeAway'];
        $current_season->grade             = isset( $post['grade'] ) ? sanitize_text_field( wp_unslash( strval( $post['grade'] ) ) ) : null;
        $current_season->max_teams         = isset( $post['max_teams'] ) ? intval( $post['max_teams'] ) : null;
        $current_season->teams_per_club    = isset( $post['teams_per_club'] ) ? intval( $post['teams_per_club'] ) : null;
        $current_season->teams_prom_relg   = isset( $post['teams_prom_relg'] ) ? intval( $post['teams_prom_relg'] ) : null;
        $current_season->lowest_promotion  = isset( $post['lowest_promotion'] ) ? intval( $post['lowest_promotion'] ) : null;
        $current_season->num_match_days    = isset( $post['num_match_days'] ) ? intval( $post['num_match_days'] ) : null;
        $current_season->round_length      = isset( $post['round_length'] ) ? intval( $post['round_length'] ) : null;
        $current_season->home_away_diff    = isset( $post['home_away_diff'] ) ? intval( $post['home_away_diff'] ) : 0;
        $current_season->filler_weeks      = isset( $post['filler_weeks'] ) ? intval( $post['filler_weeks'] ) : 0;
        $current_season->fee_competition   = isset( $post['feeClub'] ) ? floatval( $post['feeClub'] ) : null;
        $current_season->fee_event         = isset( $post['feeTeam'] ) ? floatval( $post['feeTeam'] ) : null;
        $current_season->fee_lead_time     = isset( $post['feeLeadTime'] ) ? intval( $post['feeLeadTime'] ) : null;
        $current_season->fee_id            = isset( $post['feeId'] ) ? intval( $post['feeId'] ) : null;
        if ( isset( $post['entry_events_submitted'] ) ) {
            if ( isset( $post['entry_events'] ) && is_array( $post['entry_events'] ) ) {
                $entry_events                 = wp_unslash( $post['entry_events'] );
                $entry_events                 = array_filter( $entry_events, 'is_scalar' );
                $current_season->entry_events = array_values( array_unique( array_map( 'absint', $entry_events ) ) );
            } else {
                $current_season->entry_events = [];
            }
        } elseif ( isset( $post['entry_events'] ) && is_array( $post['entry_events'] ) ) {
            $entry_events                 = wp_unslash( $post['entry_events'] );
            $entry_events                 = array_filter( $entry_events, 'is_scalar' );
            $current_season->entry_events = array_values( array_unique( array_map( 'absint', $entry_events ) ) );
        }

        return $current_season;
    }

    /**
     * Sanitises a value recursively for safe text output.
     *
     * Arrays are traversed recursively with scalar keys and values unslashed and sanitised;
     * non-scalar, non-array values are discarded and returned as null.
     *
     * @param mixed $value Value to sanitize.
     *
     * @return array|string|null Sanitized array or string, or null for unsupported value types.
     */
    private function sanitize_recursive( mixed $value ): mixed {
        if ( is_array( $value ) ) {
            $cleaned = array();
            foreach ( $value as $k => $v ) {
                $clean_key             = is_scalar( $k ) ? sanitize_text_field( wp_unslash( strval( $k ) ) ) : $k;
                $cleaned[ $clean_key ] = $this->sanitize_recursive( $v );
            }
            return $cleaned;
        }
        if ( is_scalar( $value ) ) {
            return sanitize_text_field( wp_unslash( strval( $value ) ) );
        }
        return null;
    }

    /**
     * Sanitises whitelisted form fields from submitted post data.
     *
     * @param array<string, mixed> $post Submitted form data keyed by field name.
     *
     * @return array<string, mixed> Sanitized form data containing only allowed fields.
     */
    private function sanitize_form_data( array $post ): array {
        $whitelist = array(
            'competition_id',
            'season',
            'venue',
            'grade',
            'dateOpen',
            'dateEnd',
            'dateClose',
            'dateStart',
            'max_teams',
            'teams_per_club',
            'teams_prom_relg',
            'lowest_promotion',
            'num_match_days',
            'round_length',
            'home_away_diff',
            'filler_weeks',
            'homeAway',
            'fixedMatchDates',
            'feeClub',
            'feeTeam',
            'feeLeadTime',
            'entry_fee',
            'entry_charge_id',
            'event_fee',
            'event_charge_id',
            'match_dates',
            'entry_events',
        );

        $sanitized = array();
        foreach ( $whitelist as $field ) {
            if ( ! isset( $post[ $field ] ) ) {
                continue;
            }
            $sanitized[ $field ] = $this->sanitize_recursive( $post[ $field ] );
        }

        return $sanitized;
    }
}
