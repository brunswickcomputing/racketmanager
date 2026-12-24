<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Exception;
use Racketmanager\Application\Competition\Ports\Competition_Season_Config_Validator_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Command_Interface;
use Racketmanager\Application\Ports\Competition_Config_Validator_Factory_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Application\Ports\Logger_Interface;
use Racketmanager\Application\Ports\Scheduler_Interface;
use Racketmanager\Application\Ports\Transaction_Manager_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Finance\Charge;
use Racketmanager\Domain\Shared\Date_Util;
use Racketmanager\Domain\Finance\Exceptions\Charge_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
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
     * @param Competition_Season_Command_Interface           $competition_service Competition service used to manage competition data.
     * @param Charge_Service_Interface                       $finance_service Finance service used to handle competition-related financial operations.
     * @param Competition_Season_Service_Interface           $competition_season_service Season service used to manage competition season data.
     * @param Event_Repository_Interface                     $event_repository Event repository used to access event records.
     * @param Competition_Config_Validator_Factory_Interface $validator_factory Factory used to create competition configuration validators.
     * @param Scheduler_Interface                            $scheduler Scheduler used to queue background events.
     * @param Logger_Interface                               $logger Logger.
     * @param Transaction_Manager_Interface                  $transactions Transaction manager.
     *
     * @return void
     */
    public function __construct(
        private Competition_Season_Command_Interface $competition_service,
        private Charge_Service_Interface $finance_service,
        private Competition_Season_Service_Interface $competition_season_service,
        private Event_Repository_Interface $event_repository,
        private Competition_Config_Validator_Factory_Interface $validator_factory,
        private Scheduler_Interface $scheduler,
        private Logger_Interface $logger,
        private Transaction_Manager_Interface $transactions,
    ) {
    }

    /**
     * Creates a competition configuration validator instance.
     *
     * @return Competition_Season_Config_Validator_Interface Validator used to validate competition configuration data.
     */
    private function get_validator(): Competition_Season_Config_Validator_Interface {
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
        $competition  = null;
        $error_result = $this->transactions->run(
            function () use ( $command, &$competition ) {
                return $this->validate_add_season( $command, $competition );
            }
        );
        if ( null !== $error_result ) {
            return $error_result;
        }

        $this->schedule_open_activities( (int) $competition->id, (object) $command->season_data );

        return new Action_Result_DTO(
            message: Admin_Message::SEASON_ADDED_TO_COMPETITION->value,
            message_type: Admin_Message_Type::SUCCESS,
            query_params: array(
                'season' => $command->season,
                'view'   => 'modify',
            ),
        );
    }

    /**
     * Validates command data and configuration for adding a competition season.
     *
     * @param Add_Competition_Season_Command $command Command containing competition and season data.
     * @param Competition|null               $competition Output parameter populated with the retrieved competition when found.
     *
     * @return Action_Result_DTO|null Error result if validation fails, or null if valid.
     * @throws Throwable When an error occurs during date setting.
     */
    private function validate_add_season( Add_Competition_Season_Command $command, ?Competition &$competition = null ): ?Action_Result_DTO {
        $error_result = $this->validate_competition_and_season( $command->competition_id, $command->season, $command->form_data, $competition );
        if ( null !== $error_result ) {
            return $error_result;
        }

        return $this->validate_season_settings( (object) $command->season_data, $competition, $command->form_data );
    }

    /**
     * Validates competition ID and season identifier, and retrieves the competition domain model.
     *
     * @param int|null             $competition_id Competition ID.
     * @param string|null          $season Season identifier.
     * @param array<string, mixed> $form_data Form data for error flash data.
     * @param Competition|null     $competition Output parameter populated with the retrieved competition.
     *
     * @return Action_Result_DTO|null Error result if validation or retrieval fails, null otherwise.
     */
    private function validate_competition_and_season( ?int $competition_id, ?string $season, array $form_data, ?Competition &$competition = null ): ?Action_Result_DTO {
        $validator = $this->get_validator();
        $validator = $validator->competition( $competition_id );
        if ( ! $validator->has_errors() ) {
            $validator = $validator->season( null !== $season && '' !== $season ? $season : null );
        }

        if ( $validator->has_errors() ) {
            $details = $validator->get_details();
            $fields  = $validator->get_error_fields();
            return $this->format_error_result(
                $validator->get_first_error_message() ?? Admin_Message::INVALID_COMPETITION_OR_SEASON->value,
                $this->map_field_errors( $fields, $validator->get_error_messages() ),
                $form_data,
                $this->map_field_contexts( $fields, $details->err_context ?? array() ),
            );
        }

        try {
            $competition = $this->competition_service->get_competition( $competition_id );
        } catch ( Competition_Not_Found_Exception $e ) {
            return $this->format_error_result(
                $e->getMessage(),
                array( 'competition' => $e->getMessage() ),
                $form_data,
            );
        }

        return null;
    }

    /**
     * Validates season entry events and sets competition season dates.
     *
     * @param object               $current_season Season data object.
     * @param Competition          $competition Competition entity.
     * @param array<string, mixed> $form_data Submitted form data.
     *
     * @return Action_Result_DTO|null Error result if validation fails, or null if valid.
     * @throws Throwable When an error occurs during date setting.
     */
    private function validate_season_settings( object $current_season, Competition $competition, array $form_data ): ?Action_Result_DTO {
        $entry_events_result = $this->validate_entry_events( $current_season, (int) $competition->id, null );
        if ( ! empty( $entry_events_result->error ) ) {
            $error_message = $entry_events_result->err_msgs[0] ?? Admin_Message::INVALID_ENTRY_EVENTS->value;
            return $this->format_error_result(
                $error_message,
                array( 'entry_events' => $error_message ),
                $form_data,
            );
        }

        $dates_result = $this->set_competition_dates( $current_season, $competition );
        if ( ! empty( $dates_result->error ) ) {
            return $this->format_error_result(
                Admin_Message::ERRORS_FOUND->value,
                $this->map_field_errors( $dates_result->err_flds ?? array(), $dates_result->err_codes ?? array() ),
                $form_data,
                $this->map_field_contexts( $dates_result->err_flds ?? array(), $dates_result->err_context ?? array() ),
            );
        }

        return null;
    }

    /**
     * Maps error fields and messages to an associative array.
     *
     * @param array<int, string> $err_flds Field names.
     * @param array<int, string> $err_msgs Corresponding error messages.
     *
     * @return array<string, string> Associative array of field => error message.
     */
    private function map_field_errors( array $err_flds, array $err_msgs ): array {
        $errors = array();
        foreach ( $err_flds as $i => $field ) {
            $errors[ $field ] = $err_msgs[ $i ] ?? Admin_Message::INVALID_FIELD->value;
        }

        return $errors;
    }

    /**
     * Maps error fields to their scalar context, keyed by field so it stays aligned with the errors.
     *
     * @param array<int, string>                     $err_flds Field names in the order raised.
     * @param array<int, array<string, scalar|null>> $err_context Scalar context per error in the same order.
     *
     * @return array<string, array<string, scalar|null>> Context keyed by field name.
     */
    private function map_field_contexts( array $err_flds, array $err_context ): array {
        $contexts = array();
        foreach ( $err_flds as $i => $field ) {
            $contexts[ $field ] = $err_context[ $i ] ?? array();
        }

        return $contexts;
    }

    /**
     * Creates an error action result DTO with flash errors and form data.
     *
     * @param string                                    $message Flash error message displayed to the admin.
     * @param array<string, string>                     $errors Associative array mapping field names to error codes.
     * @param array<string, mixed>                      $form_data Form data submitted with the command.
     * @param array<string, array<string, scalar|null>> $contexts Scalar context keyed by field name.
     *
     * @return Action_Result_DTO Error action result DTO.
     */
    private function format_error_result( string $message, array $errors, array $form_data, array $contexts = array() ): Action_Result_DTO {
        return new Action_Result_DTO(
            message: $message,
            message_type: Admin_Message_Type::ERROR,
            flash_data: array_merge(
                array(
                    'errors'    => $errors,
                    'form_data' => $form_data,
                ),
                $contexts ? array( 'error_context' => $contexts ) : array()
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
     * @throws Throwable When validation fails or an error occurs during date updates.
     */
    public function handle_edit_season( Edit_Competition_Season_Command $command ): Action_Result_DTO {
        $dates_result = null;
        $error_result = $this->transactions->run(
            function () use ( $command, &$dates_result ) {
                return $this->validate_edit_season( $command, $dates_result );
            }
        );
        if ( null !== $error_result ) {
            return $error_result;
        }

        $is_updated = ! empty( $dates_result->updates );

        return new Action_Result_DTO(
            message: $is_updated ? Admin_Message::SEASON_UPDATED->value : Admin_Message::NO_UPDATES->value,
            message_type: $is_updated ? Admin_Message_Type::SUCCESS : Admin_Message_Type::WARNING,
            query_params: array(
                'season' => $command->season,
                'view'   => 'modify',
            ),
        );
    }

    /**
     * Validates command data and configuration for editing a competition season.
     *
     * @param Edit_Competition_Season_Command $command Command containing competition and season data.
     * @param object|null                     $dates_result Output parameter populated with dates update results on success.
     *
     * @return Action_Result_DTO|null Error result if validation fails, or null if valid.
     * @throws Throwable When an error occurs during date setting.
     */
    private function validate_edit_season( Edit_Competition_Season_Command $command, ?object &$dates_result = null ): ?Action_Result_DTO {
        $error_result = $this->validate_competition_and_season( $command->competition_id, $command->season, $command->form_data, $competition );
        if ( null !== $error_result ) {
            return $error_result;
        }

        $current_season      = (object) $command->season_data;
        $entry_events_result = $this->validate_entry_events( $current_season, (int) $competition->id, $command->season );
        if ( ! empty( $entry_events_result->error ) ) {
            $error_message = $entry_events_result->err_msgs[0] ?? Admin_Message::INVALID_ENTRY_EVENTS->value;
            return $this->format_error_result(
                $error_message,
                array( 'entry_events' => $error_message ),
                $command->form_data,
            );
        }

        $dates_result = $this->set_competition_dates( $current_season, $competition );
        if ( ! empty( $dates_result->error ) ) {
            $dto = $this->format_error_result(
                Admin_Message::ERRORS_FOUND->value,
                $this->map_field_errors( $dates_result->err_flds ?? array(), $dates_result->err_codes ?? array() ),
                $command->form_data,
                $this->map_field_contexts( $dates_result->err_flds ?? array(), $dates_result->err_context ?? array() ),
            );
        }

        return $dto ?? null;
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
        $fee_date       = $this->calculate_fee_date( $current_season );
        $charge_updated = $this->sync_finance_charge( $current_season, $competition, $fee_date );

        $season = $competition->get_season_by_name( $current_season->name ) ?: null;

        if ( $season ) {
            $season_updated = $this->handle_existing_season_update( $season, $current_season, $competition );
        } else {
            $this->handle_new_season_addition( $current_season, $competition );
            $season_updated = false;
        }

        return $season_updated || $charge_updated;
    }

    /**
     * Calculates the fee date for a competition season based on fee lead time.
     *
     * @param object $season Season settings object containing start date and optional fee lead time (in weeks).
     *
     * @return string Calculated fee date.
     *
     * @throws Exception If date calculation fails.
     */
    private function calculate_fee_date( object $season ): string {
        if ( ! empty( $season->fee_lead_time ) ) {
            $fee_lead_time = $season->fee_lead_time * 7;
            return Date_Util::amend_date( $season->date_start, $fee_lead_time, '-' );
        }

        return $season->date_start;
    }

    /**
     * Synchronises finance charges for a competition season.
     *
     * Updates an existing charge or creates a new one when fees are configured.
     *
     * @param object      $current_season Incoming season settings.
     * @param Competition $competition Current competition domain model.
     * @param string      $fee_date Target fee date for the charge.
     *
     * @return bool True if a charge was updated or created, false otherwise.
     *
     * @throws Throwable If charge retrieval, updating, creation, or invoice scheduling fails.
     */
    private function sync_finance_charge( object $current_season, Competition $competition, string $fee_date ): bool {
        if ( ! empty( $current_season->fee_id ) ) {
            try {
                $charge   = $this->finance_service->get_charge( $current_season->fee_id );
                $response = $this->update_existing_charge( $charge, $current_season, $fee_date );
            } catch ( Charge_Not_Found_Exception ) {
                $response = $this->create_finance_charge( $current_season, $competition, $fee_date );
            }
            return $response;
        }

        if ( $this->has_configured_fees( $current_season ) ) {
            $response = $this->create_finance_charge( $current_season, $competition, $fee_date );
        } else {
            $response = false;
        }

        return $response;
    }

    /**
     * Updates an existing finance charge if season fee attributes or fee date have changed.
     *
     * @param Charge $charge Existing charge domain model.
     * @param object $current_season Incoming season settings.
     * @param string $fee_date Target fee date.
     *
     * @return bool True if the charge was updated, false otherwise.
     *
     * @throws Throwable If invoice scheduling fails.
     */
    private function update_existing_charge( Charge $charge, object $current_season, string $fee_date ): bool {
        $updated = false;

        if ( floatval( $charge->fee_competition ) !== (float) ( $current_season->fee_competition ?? 0 ) ) {
            $charge->set_fee_competition( $current_season->fee_competition );
            $updated = true;
        }

        if ( floatval( $charge->fee_event ) !== (float) ( $current_season->fee_event ?? 0 ) ) {
            $charge->set_fee_event( $current_season->fee_event );
            $updated = true;
        }

        if ( $charge->date !== $fee_date ) {
            $charge->set_date( $fee_date );
            $updated = true;
        }

        if ( $updated && isset( $charge->id ) ) {
            $this->schedule_invoice_send( (int) $charge->id );
        }

        return $updated;
    }

    /**
     * Creates a new finance charge and schedules invoice delivery.
     *
     * @param object      $current_season Incoming season settings.
     * @param Competition $competition Current competition domain model.
     * @param string      $fee_date Target fee date.
     *
     * @return bool Always true on successful creation.
     *
     * @throws Throwable If charge persistence or invoice scheduling fails.
     */
    private function create_finance_charge( object $current_season, Competition $competition, string $fee_date ): bool {
        $charge                  = new stdClass();
        $charge->competition_id  = $competition->id;
        $charge->season          = $current_season->name;
        $charge->date            = $fee_date;
        $charge->fee_competition = $current_season->fee_competition;
        $charge->fee_event       = $current_season->fee_event;

        try {
            $result = $this->finance_service->add_charge( $charge );
        } catch ( Validation_Failed_Exception ) {
            return true;
        }
        if ( is_object( $result ) && isset( $result->id ) ) {
            $this->schedule_invoice_send( (int) $result->id );
        }

        return true;
    }

    /**
     * Checks whether any competition or event fee is configured.
     *
     * @param object $season Season settings object.
     *
     * @return bool True if fees are configured, false otherwise.
     */
    private function has_configured_fees( object $season ): bool {
        return ! empty( $season->fee_competition ) || ! empty( $season->fee_event );
    }

    /**
     * Handles updating an existing season and cascading updates to events.
     *
     * @param array       $season Existing stored season array.
     * @param object      $current_season Incoming season settings.
     * @param Competition $competition Current competition domain model.
     *
     * @return bool True if season updates were persisted, false otherwise.
     *
     * @throws Throwable If match date recalculation, persistence, or event updates fail.
     */
    private function handle_existing_season_update( array $season, object $current_season, Competition $competition ): bool {
        $match_days_change = false;
        $updates           = $this->sync_season_attributes( $season, $current_season, $competition, $match_days_change );

        if ( ! $updates ) {
            return false;
        }

        if ( $match_days_change ) {
            $season['match_dates'] = $this->set_match_dates( $current_season );
        }

        $persisted = $this->competition_service->update_season( $competition, $season );
        $this->cascade_season_to_events( $competition, $season );

        return $persisted;
    }

    /**
     * Synchronises and diffs season attributes from incoming settings into the existing season array.
     *
     * @param array       $season Stored season array (modified by reference).
     * @param object      $current_season Incoming season settings.
     * @param Competition $competition Current competition domain model.
     * @param bool        $match_days_change Flag set to true if num_match_days changed (modified by reference).
     *
     * @return bool True if any season attribute was changed, false otherwise.
     */
    private function sync_season_attributes( array &$season, object $current_season, Competition $competition, bool &$match_days_change ): bool {
        $common_fields = array(
            'date_open',
            'date_end',
            'date_start',
            'date_closing',
            'round_length',
            'fixed_match_dates',
            'home_away',
            'grade',
        );

        $updates = $this->sync_fields( $season, $current_season, $common_fields );

        if ( $competition->is_league ) {
            $league_fields = array(
                'max_teams',
                'teams_per_club',
                'teams_prom_relg',
                'lowest_promotion',
                'filler_weeks',
            );

            $updates = $this->sync_fields( $season, $current_season, $league_fields ) || $updates;

            if ( $this->sync_field( $season, 'num_match_days', $current_season->num_match_days ?? null ) ) {
                $match_days_change = true;
                $updates           = true;
            }
        } else {
            $updates = $this->sync_field( $season, 'venue', $current_season->venue ?? null ) || $updates;
        }

        if ( $competition->is_league || $competition->is_cup ) {
            $updates = $this->sync_field( $season, 'home_away_diff', $current_season->home_away_diff ?? null ) || $updates;
        }

        $incoming_competition_code = ! empty( $current_season->competition_code ) ? $current_season->competition_code : null;
        $updates                   = $this->sync_field( $season, 'competition_code', $incoming_competition_code ) || $updates;

        if ( property_exists( $current_season, 'entry_events' ) ) {
            $existing_entry_events = $this->resolve_entry_events( $season );
            $new_entry_events      = $this->resolve_entry_events( $current_season );

            if ( $existing_entry_events !== $new_entry_events ) {
                $updates                = true;
                $season['entry_events'] = $new_entry_events;
            }
        }

        return $updates;
    }

    /**
     * Resolves the entry events from a season array or object.
     *
     * @param array|object|null $season Season data containing an entry_events value, or null.
     *
     * @return array|null Entry events cast to an array, or null when unavailable.
     */
    private function resolve_entry_events( array|object|null $season ): ?array {
        if ( is_object( $season ) ) {
            return null !== $season->entry_events ? (array) $season->entry_events : null;
        } elseif ( is_array( $season ) ) {
            return isset( $season['entry_events'] ) ? (array) $season['entry_events'] : null;
        } else {
            return null;
        }
    }

    /**
     * Synchronises a list of field attributes from a source object into the target season array.
     *
     * @param array    $season Target season array (modified by reference).
     * @param object   $source Source object containing properties.
     * @param string[] $fields List of field names to synchronise.
     *
     * @return bool True if any field was updated, false otherwise.
     */
    private function sync_fields( array &$season, object $source, array $fields ): bool {
        $updated = false;

        foreach ( $fields as $field ) {
            if ( $this->sync_field( $season, $field, $source->$field ?? null ) ) {
                $updated = true;
            }
        }

        return $updated;
    }

    /**
     * Synchronises a single field into the target season array if absent or changed.
     *
     * @param array  $season Target season array (modified by reference).
     * @param string $field Field key name.
     * @param mixed  $new_value New value to assign.
     *
     * @return bool True if the field value was changed, false otherwise.
     */
    private function sync_field( array &$season, string $field, mixed $new_value ): bool {
        if ( empty( $season[ $field ] ) || $season[ $field ] !== $new_value ) {
            $season[ $field ] = $new_value;
            return true;
        }

        return false;
    }

    /**
     * Cascades updated season settings to all events associated with a competition.
     *
     * @param Competition $competition Current competition domain model.
     * @param array       $season Stored season array.
     *
     * @return void
     */
    private function cascade_season_to_events( Competition $competition, array $season ): void {
        $events = $this->competition_service->get_events_for_competition( (int) $competition->get_id() );
        if ( ! $events ) {
            return;
        }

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

    /**
     * Handles adding a brand-new season to a competition and cascading to events.
     *
     * @param object      $current_season Incoming season settings.
     * @param Competition $competition Current competition domain model.
     *
     * @return void
     *
     * @throws Exception If match date generation fails.
     */
    private function handle_new_season_addition( object $current_season, Competition $competition ): void {
        if ( empty( $current_season->num_match_days ) && ! empty( $competition->num_match_days ) ) {
            $current_season->num_match_days = $competition->num_match_days;
        }
        $current_season->match_dates = $this->set_match_dates( $current_season );
        $season                      = $current_season;
        if ( $this->competition_service->add_season( $competition, $season ) ) {
            $this->competition_season_service->cascade_season_to_events( $competition, $season );
        }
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
     * @throws Exception When a match date cannot be amended.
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
     * @throws Throwable When an error occurs during scheduling.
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
            $this->scheduler->clear_event( $schedule_name, $schedule_args );
            $res = $this->scheduler->schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
            if ( ! $res ) {
                $this->logger->error( sprintf( 'Failed to schedule %s event', $schedule_name ) );
            }
        }

        if ( ! empty( $season->date_closing ) && $today <= $season->date_closing ) {
            $chase_date     = Date_Util::amend_date( $season->date_closing, 7, '-' );
            $day            = (int) substr( $chase_date, 8, 2 );
            $month          = (int) substr( $chase_date, 5, 2 );
            $year           = (int) substr( $chase_date, 0, 4 );
            $schedule_start = mktime( 0, 0, 1, $month, $day, $year );
            $schedule_name  = 'rm_notify_team_entry_reminder';
            $this->scheduler->clear_event( $schedule_name, $schedule_args );
            $res = $this->scheduler->schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
            if ( ! $res ) {
                $this->logger->error( sprintf( 'Failed to schedule %s event', $schedule_name ) );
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
        $this->scheduler->clear_event( $schedule_name, $schedule_args );
        $this->scheduler->schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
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
        $this->scheduler->clear_event( $schedule_name, $schedule_args );
        $this->scheduler->schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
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

        if ( ! property_exists( $current_season, 'entry_events' ) || empty( $current_season->entry_events ) ) {
            return $result;
        }

        if ( ! is_array( $current_season->entry_events ) ) {
            $result->error      = true;
            $result->err_flds[] = 'entry_events';
            $result->err_msgs[] = Admin_Message::INVALID_ENTRY_EVENTS_FORMAT->value;
            return $result;
        }

        $season_param     = ! empty( $season ) ? $season : null;
        $available_events = $this->competition_service->get_events_for_competition( $competition_id, $season_param );

        $valid_event_ids = array();
        foreach ( $available_events as $ev ) {
            $valid_event_ids[] = (int) ( is_object( $ev ) ? ( $ev->id ?? 0 ) : $ev );
        }

        foreach ( $current_season->entry_events as $event_id ) {
            if ( ! is_int( $event_id ) || $event_id <= 0 || ! in_array( $event_id, $valid_event_ids, true ) ) {
                $result->error      = true;
                $result->err_flds[] = 'entry_events';
                $result->err_msgs[] = Admin_Message::ENTRY_EVENTS_NOT_AVAILABLE->value;
                break;
            }
        }

        return $result;
    }
}
