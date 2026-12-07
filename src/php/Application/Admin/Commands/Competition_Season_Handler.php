<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

use Racketmanager\Application\Competition\Ports\Competition_Config_Validator_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Service_Interface;
use Racketmanager\Application\Ports\Competition_Config_Validator_Factory_Interface;
use Racketmanager\Application\Ports\Finance_Service_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Admin\DTO\Action_Result_DTO;
use Racketmanager\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Shared\Date_Util;
use Racketmanager\Exceptions\Charge_Not_Found_Exception;
use Racketmanager\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Wp_Scheduler;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use stdClass;
use Throwable;

/**
 * Coordinates competition season administration workflows.
 *
 * Validates competition and season input, resolves related competition data, prepares season date and entry-event state, and returns action results for admin UI messaging instead of surfacing expected validation failures as exceptions.
 */
final readonly class Competition_Season_Handler {
    /**
     * Creates a service instance with its competition, finance, season, event, and validator dependencies.
     *
     * @param Competition_Service_Interface                  $competition_service Competition service used to manage competition data.
     * @param Finance_Service_Interface                      $finance_service Finance service used to handle competition-related financial operations.
     * @param Competition_Season_Service_Interface           $competition_season_service Season service used to manage competition season data.
     * @param Event_Repository_Interface                     $event_repository Event repository used to access event records.
     * @param Competition_Config_Validator_Factory_Interface $validator_factory Factory used to create competition configuration validators.
     *
     * @return void
     */
    public function __construct(
        private Competition_Service_Interface $competition_service,
        private Finance_Service_Interface $finance_service,
        private Competition_Season_Service_Interface $competition_season_service,
        private Event_Repository_Interface $event_repository,
        private Competition_Config_Validator_Factory_Interface $validator_factory,
    ) {
    }

    /**
     * Creates a competition configuration validator instance.
     *
     * @return Competition_Config_Validator_Interface Validator used to validate competition configuration data.
     */
    private function get_validator(): Competition_Config_Validator_Interface {
        return $this->validator_factory->create();
    }

    /**
     * Handles adding a season to a competition.
     *
     * Validates the competition, season, entry events, and date data before scheduling season opening activities; returns an error result with flash form data when validation fails.
     *
     * @param Add_Competition_Season_Command $command Command containing the competition identifier, season value, season data, and submitted form data.
     *
     * @return Action_Result_DTO Result describing whether the season was added, including admin message details and any redirect query parameters or validation flash data.
     * @throws Throwable When validation fails.
     */
    public function handle_add_season( Add_Competition_Season_Command $command ): Action_Result_DTO {
        $competition_id = $command->competition_id;
        $season         = $command->season;

        $validator = $this->get_validator();
        $validator = $validator->competition( $competition_id );
        if ( ! $validator->has_errors() ) {
            $validator = $validator->season( null !== $season && '' !== $season ? $season : null );
        }

        if ( $validator->has_errors() ) {
            $err_flds = $validator->get_error_fields();
            $err_msgs = $validator->get_error_messages();
            $errors   = array();
            foreach ( $err_flds as $i => $field ) {
                $errors[ $field ] = $err_msgs[ $i ] ?? __( 'Invalid field', 'racketmanager' );
            }

            return new Action_Result_DTO(
                message: $validator->get_first_error_message() ?? __( 'Invalid competition or season', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'errors'    => $errors,
                    'form_data' => $command->form_data,
                ),
            );
        }

        try {
            $competition = $this->competition_service->get_competition( $competition_id );
        } catch ( Competition_Not_Found_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'errors'    => array( 'competition' => $e->getMessage() ),
                    'form_data' => $command->form_data,
                ),
            );
        }

        $current_season      = (object) $command->season_data;
        $entry_events_result = $this->validate_entry_events( $current_season, (int) $competition->id, null );
        if ( ! empty( $entry_events_result->error ) ) {
            return new Action_Result_DTO(
                message: $entry_events_result->err_msgs[0] ?? __( 'Invalid entry events', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'errors'    => array( 'entry_events' => $entry_events_result->err_msgs[0] ?? __( 'Invalid entry events', 'racketmanager' ) ),
                    'form_data' => $command->form_data,
                ),
            );
        }

        $dates_result = $this->set_competition_dates( $current_season, $competition );

        if ( ! empty( $dates_result->error ) ) {
            $err_flds = $dates_result->err_flds ?? array();
            $err_msgs = $dates_result->err_msgs ?? array();
            $errors   = array();
            foreach ( $err_flds as $i => $field ) {
                $errors[ $field ] = $err_msgs[ $i ] ?? __( 'Invalid field', 'racketmanager' );
            }

            return new Action_Result_DTO(
                message: __( 'Errors found', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'errors'    => $errors,
                    'form_data' => $command->form_data,
                ),
            );
        }

        $this->schedule_open_activities( (int) $competition->id, $current_season );

        return new Action_Result_DTO(
            message: __( 'Season added to competition', 'racketmanager' ),
            message_type: Admin_Message_Type::SUCCESS,
            query_params: array(
                'season' => $season,
                'view'   => 'modify',
            ),
        );
    }

    /**
     * Handles an admin request to edit a competition season.
     *
     * Validates the competition, season, entry events, and season dates before applying date updates, returning an action result with admin messages, flash validation data, or redirect query parameters.
     *
     * @param Edit_Competition_Season_Command $command Command containing the competition identifier, season identifier, submitted season data, and form data.
     *
     * @return Action_Result_DTO Result describing validation failure, successful update, or no-op status.
     */
    public function handle_edit_season( Edit_Competition_Season_Command $command ): Action_Result_DTO {
        $competition_id = $command->competition_id;
        $season         = $command->season;

        $validator = $this->get_validator();
        $validator = $validator->competition( $competition_id );
        if ( ! $validator->has_errors() ) {
            $validator = $validator->season( null !== $season && '' !== $season ? $season : null );
        }

        if ( $validator->has_errors() ) {
            $err_flds = $validator->get_error_fields();
            $err_msgs = $validator->get_error_messages();
            $errors   = array();
            foreach ( $err_flds as $i => $field ) {
                $errors[ $field ] = $err_msgs[ $i ] ?? __( 'Invalid field', 'racketmanager' );
            }

            return new Action_Result_DTO(
                message: $validator->get_first_error_message() ?? __( 'Invalid competition or season', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'errors'    => $errors,
                    'form_data' => $command->form_data,
                ),
            );
        }

        try {
            $competition = $this->competition_service->get_competition( $competition_id );
        } catch ( Competition_Not_Found_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'errors'    => array( 'competition' => $e->getMessage() ),
                    'form_data' => $command->form_data,
                ),
            );
        }

        $current_season      = (object) $command->season_data;
        $entry_events_result = $this->validate_entry_events( $current_season, (int) $competition->id, $season );
        if ( ! empty( $entry_events_result->error ) ) {
            return new Action_Result_DTO(
                message: $entry_events_result->err_msgs[0] ?? __( 'Invalid entry events', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'errors'    => array( 'entry_events' => $entry_events_result->err_msgs[0] ?? __( 'Invalid entry events', 'racketmanager' ) ),
                    'form_data' => $command->form_data,
                ),
            );
        }

        $dates_result = $this->set_competition_dates( $current_season, $competition );

        if ( ! empty( $dates_result->error ) ) {
            $err_flds = $dates_result->err_flds ?? array();
            $err_msgs = $dates_result->err_msgs ?? array();
            $errors   = array();
            foreach ( $err_flds as $i => $field ) {
                $errors[ $field ] = $err_msgs[ $i ] ?? __( 'Invalid field', 'racketmanager' );
            }

            return new Action_Result_DTO(
                message: __( 'Errors found', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'errors'    => $errors,
                    'form_data' => $command->form_data,
                ),
            );
        }

        if ( ! empty( $dates_result->updates ) ) {
            return new Action_Result_DTO(
                message: __( 'Season updated', 'racketmanager' ),
                message_type: Admin_Message_Type::SUCCESS,
                query_params: array(
                    'season' => $season,
                    'view'   => 'modify',
                ),
            );
        }

        return new Action_Result_DTO(
            message: __( 'No updates', 'racketmanager' ),
            message_type: Admin_Message_Type::WARNING,
            query_params: array(
                'season' => $season,
                'view'   => 'modify',
            ),
        );
    }

    /**
     * Validates and applies season date and fixture settings for a competition.
     *
     * Updates the competition season settings only when validation passes, applying league-specific validation rules for team limits and promotion/relegation settings, or venue validation for non-league competitions.
     *
     * @param object      $current_season Season settings to validate and persist.
     * @param Competition $competition Competition that determines the applicable validation rules.
     *
     * @return object Validation details when validation fails, or an object containing the update result when it succeeds.
     *
     * @throws Throwable If validator creation, validation, or season settings persistence fails.
     */
    private function set_competition_dates( object $current_season, Competition $competition ): object {
        $return    = new stdClass();
        $validator = $this->get_validator();
        $validator = $validator->season( $current_season->name ? (string) $current_season->name : null );
        $validator = $validator->grade( $current_season->grade );
        $validator = $validator->date( $current_season->date_open, 'open' );
        $validator = $validator->date( $current_season->date_end, 'end' );
        $validator = $validator->date( $current_season->date_closing, 'closing' );
        $validator = $validator->date( $current_season->date_start, 'start' );
        if ( $competition->is_league ) {
            $validator = $validator->max_teams( $current_season->max_teams );
            $validator = $validator->teams_per_club( $current_season->teams_per_club );
            $validator = $validator->teams_prom_relg( $current_season->teams_prom_relg, $current_season->teams_per_club );
            $validator = $validator->lowest_promotion( $current_season->lowest_promotion );
            $validator = $validator->num_match_days( $current_season->num_match_days );
        } else {
            $validator = $validator->venue( $current_season->venue );
        }
        $validator = $validator->match_date_option( $current_season->fixed_match_dates );
        $validator = $validator->fixture_type( $current_season->home_away );
        $validator = $validator->round_length( $current_season->round_length );
        $validator = $validator->fixture_gap( $current_season->home_away_diff );
        $validator = $validator->filler_weeks( $current_season->filler_weeks );
        $validator = $validator->fees(
            null === $current_season->fee_lead_time ? null : (string) $current_season->fee_lead_time,
            null === $current_season->fee_competition ? null : (string) $current_season->fee_competition,
            null === $current_season->fee_event ? null : (string) $current_season->fee_event
        );

        if ( ! $validator->has_errors() ) {
            $return->updates = $this->update_competition_season_settings( $current_season, $competition );
        } else {
            $return = $validator->get_details();
        }

        return $return;
    }

    /**
     * Updates stored settings for the current competition season.
     *
     * May update related finance charge details, schedule invoice delivery, recalculate match dates when league match-day counts change, and persist season changes through the competition service.
     *
     * @param object      $current_season Incoming season settings to compare against the stored competition season.
     * @param Competition $competition Competition whose matching season settings should be updated.
     *
     * @return bool True when season settings were persisted as updated, false when no stored season changes were required.
     *
     * @throws Throwable If date calculation, finance charge retrieval/update, invoice scheduling, match-date generation, or competition persistence fails.
     */
    private function update_competition_season_settings( object $current_season, Competition $competition ): bool {
        $updates = false;
        if ( ! empty( $current_season->fee_lead_time ) ) {
            $fee_lead_time = $current_season->fee_lead_time * 7;
            $fee_date      = Date_Util::amend_date( $current_season->date_start, $fee_lead_time, '-' );
        } else {
            $fee_date = $current_season->date_start;
        }

        if ( ! empty( $current_season->fee_id ) ) {
            try {
                $charge        = $this->finance_service->get_charge( $current_season->fee_id );
                $charge_update = false;
                if ( floatval( $charge->fee_competition ) !== $current_season->fee_competition ) {
                    $charge->set_fee_competition( $current_season->fee_competition );
                    $charge_update = true;
                }
                if ( floatval( $charge->fee_event ) !== $current_season->fee_event ) {
                    $charge->set_fee_event( $current_season->fee_event );
                    $charge_update = true;
                }
                if ( $charge->date !== $fee_date ) {
                    $charge->set_date( $fee_date );
                    $charge_update = true;
                }
                if ( $charge_update ) {
                    $this->schedule_invoice_send( (int) $charge->id );
                }
            } catch ( Charge_Not_Found_Exception ) {
                $charge_create = true;
            }
        } elseif ( ! empty( $current_season->fee_competition ) || ! empty( $current_season->fee_event ) ) {
            $charge_create = true;
        }

        $season = empty( $competition->get_season_by_name( $current_season->name ) ) ? null : $competition->get_season_by_name( $current_season->name );
        if ( $season ) {
            if ( empty( $season['date_open'] ) || $season['date_open'] !== $current_season->date_open ) {
                $updates             = true;
                $season['date_open'] = $current_season->date_open;
            }
            if ( empty( $season['date_end'] ) || $season['date_end'] !== $current_season->date_end ) {
                $updates            = true;
                $season['date_end'] = $current_season->date_end;
            }
            if ( empty( $season['date_start'] ) || $season['date_start'] !== $current_season->date_start ) {
                $updates              = true;
                $season['date_start'] = $current_season->date_start;
            }
            if ( empty( $season['date_closing'] ) || $season['date_closing'] !== $current_season->date_closing ) {
                $updates                = true;
                $season['date_closing'] = $current_season->date_closing;
            }
            if ( $competition->is_league ) {
                if ( empty( $season['max_teams'] ) || $season['max_teams'] !== $current_season->max_teams ) {
                    $updates             = true;
                    $season['max_teams'] = $current_season->max_teams;
                }
                if ( empty( $season['teams_per_club'] ) || $season['teams_per_club'] !== $current_season->teams_per_club ) {
                    $updates                  = true;
                    $season['teams_per_club'] = $current_season->teams_per_club;
                }
                if ( empty( $season['teams_prom_relg'] ) || $season['teams_prom_relg'] !== $current_season->teams_prom_relg ) {
                    $updates                   = true;
                    $season['teams_prom_relg'] = $current_season->teams_prom_relg;
                }
                if ( empty( $season['lowest_promotion'] ) || $season['lowest_promotion'] !== $current_season->lowest_promotion ) {
                    $updates                    = true;
                    $season['lowest_promotion'] = $current_season->lowest_promotion;
                }
                if ( empty( $season['num_match_days'] ) || $season['num_match_days'] !== $current_season->num_match_days ) {
                    $match_days_change        = true;
                    $updates                  = true;
                    $season['num_match_days'] = $current_season->num_match_days;
                }
                if ( empty( $season['filler_weeks'] ) || $season['filler_weeks'] !== $current_season->filler_weeks ) {
                    $updates                = true;
                    $season['filler_weeks'] = $current_season->filler_weeks;
                }
            } elseif ( ( $season['venue'] ?? null ) !== $current_season->venue ) {
                $updates         = true;
                $season['venue'] = $current_season->venue;
            }
            if ( ( $competition->is_league || $competition->is_cup ) && ( empty( $season['home_away_diff'] ) || $season['home_away_diff'] !== $current_season->home_away_diff ) ) {
                $updates                  = true;
                $season['home_away_diff'] = $current_season->home_away_diff;
            }
            if ( empty( $season['round_length'] ) || $season['round_length'] !== $current_season->round_length ) {
                $updates                = true;
                $season['round_length'] = $current_season->round_length;
            }
            if ( empty( $season['competition_code'] ) ) {
                if ( ! empty( $current_season->competition_code ) ) {
                    $updates                    = true;
                    $season['competition_code'] = $current_season->competition_code;
                } else {
                    $season['competition_code'] = null;
                }
            } elseif ( $season['competition_code'] !== $current_season->competition_code ) {
                $updates                    = true;
                $season['competition_code'] = $current_season->competition_code;
            }
            if ( empty( $season['fixed_match_dates'] ) || $season['fixed_match_dates'] !== $current_season->fixed_match_dates ) {
                $updates                     = true;
                $season['fixed_match_dates'] = $current_season->fixed_match_dates;
            }
            if ( empty( $season['home_away'] ) || $season['home_away'] !== $current_season->home_away ) {
                $updates             = true;
                $season['home_away'] = $current_season->home_away;
            }
            if ( empty( $season['grade'] ) || $season['grade'] !== $current_season->grade ) {
                $updates         = true;
                $season['grade'] = $current_season->grade;
            }
            if ( property_exists( $current_season, 'entry_events' ) ) {
                $existing_entry_events = isset( $season['entry_events'] ) ? (array) $season['entry_events'] : null;
                $new_entry_events      = null !== $current_season->entry_events ? (array) $current_season->entry_events : null;
                if ( $existing_entry_events !== $new_entry_events ) {
                    $updates                = true;
                    $season['entry_events'] = $new_entry_events;
                }
            }
            if ( $updates ) {
                if ( ! empty( $match_days_change ) ) {
                    $season['match_dates'] = $this->set_match_dates( $current_season );
                }
                $updates = $this->competition_service->update_season( $competition, $season );
                $events  = $this->competition_service->get_events_for_competition( (int) $competition->get_id() );
                if ( $events ) {
                    $event_season                   = array();
                    $event_season['name']           = $season['name'];
                    $event_season['home_away']      = $season['home_away'];
                    $event_season['num_match_days'] = $season['num_match_days'];
                    $event_season['match_dates']    = $season['match_dates'] ?? array();
                    foreach ( $events as $event ) {
                        if ( $event->update_season( $event_season ) && ! empty( $event->id ) ) {
                            $this->event_repository->update_seasons( (int) $event->id, $event->get_seasons() );
                        }
                    }
                }
            }
        } else {
            $current_season->match_dates = $this->set_match_dates( $current_season );
            $season                      = $current_season;
            if ( $this->competition_service->add_season( $competition, $season ) ) {
                $this->competition_season_service->cascade_season_to_events( $competition, $season );
            }
        }

        if ( ! empty( $charge_create ) ) {
            $charge                  = new stdClass();
            $charge->competition_id  = $competition->id;
            $charge->season          = $current_season->name;
            $charge->date            = $fee_date;
            $charge->fee_competition = $current_season->fee_competition;
            $charge->fee_event       = $current_season->fee_event;
            $charge                  = $this->finance_service->add_charge( $charge );
            if ( is_object( $charge ) && isset( $charge->id ) ) {
                $this->schedule_invoice_send( (int) $charge->id );
            }
            $updates = true;
        } elseif ( ! empty( $charge_update ) ) {
            $updates = true;
        }

        return (bool) $updates;
    }

    /**
     * Builds the scheduled match dates for a season.
     *
     * Applies the configured round interval from the season start date and, for home-and-away seasons, optionally inserts the configured home-away gap at the halfway point.
     *
     * @param object{date_start: string, round_length: int, num_match_days?: int|string|null, home_away?: mixed, home_away_diff?: int|string|null} $season Season scheduling data used to calculate match dates.
     *
     * @return array<int, string> Zero-based list of calculated match dates.
     *
     * @throws \Exception When a match date cannot be amended.
     */
    private function set_match_dates( object $season ): array {
        $match_dates  = array();
        $date_start   = $season->date_start;
        $round_length = $season->round_length;
        if ( ! empty( $season->home_away ) ) {
            $halfway = (int) ( ( $season->num_match_days ?? 0 ) / 2 );
        } else {
            $halfway = null;
        }

        $num_match_days = (int) ( $season->num_match_days ?? 0 );
        for ( $i = 0; $i < $num_match_days; ++$i ) {
            if ( $i === $halfway && ! empty( $season->home_away_diff ) ) {
                $days_diff  = (int) $season->home_away_diff * 7;
                $date_start = Date_Util::amend_date( $date_start, $days_diff );
            }
            $match_dates[ $i ] = $date_start;
            $date_start        = Date_Util::amend_date( $date_start, $round_length );
        }

        return $match_dates;
    }

    /**
     * Schedules opening activities for a competition season.
     *
     * Returns without scheduling when the competition cannot be found, schedules team competition emails,
     * and schedules team ratings only for competitions that use team entries.
     *
     * @param int    $competition_id Competition identifier.
     * @param object $season Season data used to schedule opening activities.
     *
     * @return void
     */
    private function schedule_open_activities( int $competition_id, object $season ): void {
        try {
            $competition = $this->competition_service->get_competition( $competition_id );
        } catch ( Competition_Not_Found_Exception ) {
            return;
        }

        $this->schedule_team_competition_emails( $competition_id, $season );
        if ( ! empty( $competition->is_team_entry ) ) {
            $this->schedule_team_ratings( $competition_id, $season );
        }
    }

    /**
     * Schedules team competition notification emails for the season opening and reminder dates.
     *
     * Clears any existing matching WordPress cron events before scheduling new ones, and logs scheduling failures instead of throwing when WordPress returns false or a WP_Error.
     *
     * @param int                                                                      $competition_id Competition identifier used in the scheduled event arguments.
     * @param object{name: mixed, date_open?: string|null, date_closing?: string|null} $season Season data containing the season name and optional opening and closing dates.
     *
     * @return void
     *
     * @throws Throwable If clearing scheduled events or amending the reminder date fails.
     */
    private function schedule_team_competition_emails( int $competition_id, object $season ): void {
        $today         = gmdate( 'Y-m-d' );
        $schedule_args = array( $competition_id, intval( $season->name ) );

        if ( ! empty( $season->date_open ) && $today <= $season->date_open ) {
            $schedule_date  = strtotime( $season->date_open );
            $day            = intval( gmdate( 'd', $schedule_date ) );
            $month          = intval( gmdate( 'm', $schedule_date ) );
            $year           = intval( gmdate( 'Y', $schedule_date ) );
            $schedule_start = mktime( 0, 0, 1, $month, $day, $year );
            $schedule_name  = 'rm_notify_team_entry_open';
            Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
            $res = wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
            if ( false === $res || is_wp_error( $res ) ) {
                error_log( sprintf( 'Failed to schedule %s event', $schedule_name ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }

        if ( ! empty( $season->date_closing ) && $today <= $season->date_closing ) {
            $chase_date     = Date_Util::amend_date( $season->date_closing, 7, '-' );
            $day            = (int) substr( $chase_date, 8, 2 );
            $month          = (int) substr( $chase_date, 5, 2 );
            $year           = (int) substr( $chase_date, 0, 4 );
            $schedule_start = mktime( 0, 0, 1, $month, $day, $year );
            $schedule_name  = 'rm_notify_team_entry_reminder';
            Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
            $res = wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
            if ( false === $res || is_wp_error( $res ) ) {
                error_log( sprintf( 'Failed to schedule %s event', $schedule_name ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }
    }

    /**
     * Schedules team rating calculation for a competition season.
     *
     * Clears any existing matching rating calculation event before scheduling a new single WordPress cron event for the season closing date, or for the current UTC hour when no closing date is set.
     *
     * @param int                                                          $competition_id Competition identifier passed to the scheduled rating calculation.
     * @param object{date_closing?: string|null, name: int|string|numeric} $season Season data containing the optional closing date and season name.
     *
     * @return void
     */
    private function schedule_team_ratings( int $competition_id, object $season ): void {
        if ( empty( $season->date_closing ) ) {
            $day            = intval( gmdate( 'd' ) );
            $month          = intval( gmdate( 'm' ) );
            $year           = intval( gmdate( 'Y' ) );
            $hour           = intval( gmdate( 'H' ) );
            $schedule_start = mktime( $hour, 0, 0, $month, $day, $year );
        } else {
            $schedule_date  = strtotime( $season->date_closing );
            $day            = intval( gmdate( 'd', $schedule_date ) );
            $month          = intval( gmdate( 'm', $schedule_date ) );
            $year           = intval( gmdate( 'Y', $schedule_date ) );
            $schedule_start = mktime( 23, 59, 0, $month, $day, $year );
        }

        $schedule_name = 'rm_calculate_team_ratings';
        $schedule_args = array( $competition_id, intval( $season->name ) );
        Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
        wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
    }

    /**
     * Schedules a single invoice-send event for a future charge date.
     *
     * Silently skips missing charges and charges dated today or earlier, and replaces any
     * existing scheduled invoice-send event for the same charge before scheduling a new one.
     *
     * @param int $charge_id Charge ID to schedule invoice sending for.
     *
     * @return void
     *
     * @throws Throwable If retrieving the charge or updating the scheduled event fails with an uncaught exception.
     */
    private function schedule_invoice_send( int $charge_id ): void {
        try {
            $charge = $this->finance_service->get_charge( $charge_id );
        } catch ( Charge_Not_Found_Exception ) {
            return;
        }

        $today = gmdate( 'Y-m-d' );
        if ( $today >= $charge->date ) {
            return;
        }

        $schedule_date  = strtotime( $charge->date );
        $day            = intval( gmdate( 'd', $schedule_date ) );
        $month          = intval( gmdate( 'm', $schedule_date ) );
        $year           = intval( gmdate( 'Y', $schedule_date ) );
        $schedule_start = mktime( 0, 0, 1, $month, $day, $year );
        $schedule_name  = 'rm_send_invoices';
        $schedule_args  = array( $charge_id );
        Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
        wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
    }

    /**
     * Validates selected entry events against the events available for a competition season.
     *
     * Treats a missing, null, or empty entry_events property as valid, and records the
     * first format or availability error in the returned validation result.
     *
     * @param object          $current_season Season data object with an optional entry_events array of positive integer event IDs.
     * @param int             $competition_id Competition ID used to retrieve available events.
     * @param string|int|null $season Season identifier used to scope event lookup; an empty string is treated as null.
     *
     * @return stdClass Validation result containing error, err_flds, and err_msgs properties.
     *
     * @throws Throwable If available events cannot be retrieved from the competition service.
     */
    private function validate_entry_events( object $current_season, int $competition_id, string|int|null $season ): stdClass {
        $result           = new stdClass();
        $result->error    = false;
        $result->err_flds = array();
        $result->err_msgs = array();

        if ( ! property_exists( $current_season, 'entry_events' ) || null === $current_season->entry_events ) {
            return $result;
        }

        if ( ! is_array( $current_season->entry_events ) ) {
            $result->error      = true;
            $result->err_flds[] = 'entry_events';
            $result->err_msgs[] = __( 'Invalid entry events format', 'racketmanager' );
            return $result;
        }

        if ( empty( $current_season->entry_events ) ) {
            return $result;
        }

        $available_events = $this->competition_service->get_events_for_competition(
            $competition_id,
            null !== $season && '' !== (string) $season ? $season : null
        );

        $valid_event_ids = array_map(
            static fn( $ev ): int => (int) ( is_object( $ev ) ? ( $ev->id ?? ( method_exists( $ev, 'get_id' ) ? $ev->get_id() : 0 ) ) : $ev ),
            $available_events
        );

        foreach ( $current_season->entry_events as $event_id ) {
            if ( ! is_int( $event_id ) || $event_id <= 0 || ! in_array( $event_id, $valid_event_ids, true ) ) {
                $result->error      = true;
                $result->err_flds[] = 'entry_events';
                $result->err_msgs[] = __( 'One or more selected entry events are not available for this competition season', 'racketmanager' );
                return $result;
            }
        }

        return $result;
    }
}
