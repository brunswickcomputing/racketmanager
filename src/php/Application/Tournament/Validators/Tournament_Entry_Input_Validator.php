<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Validators;

use LogicException;
use Racketmanager\Application\Player\Ports\Player_Roster_Policy_Interface;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Application\Tournament\Tournament_Error;
use Racketmanager\Domain\Event\Event_Eligibility_Policy;
use Racketmanager\Domain\Event\Event_Eligibility_Result;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use stdClass;

/**
 * Validates input submitted for tournament entries and related player details.
 *
 * Provides a fluent validation interface for checking entry prerequisites such
 * as login status, club membership, selected events, tournament availability,
 * season selection, contact details, player existence, duplicate email
 * addresses, duplicate LTA Tennis Numbers, and partner eligibility.
 *
 * Validation failures are accumulated rather than thrown for normal invalid
 * input, allowing callers to inspect the collected error state after chaining
 * validation methods. Repository-backed checks require a player repository to be
 * supplied at construction time and throw a LogicException when invoked without
 * one.
 *
 * Intended for server-side validation of tournament entry requests before
 * persisting or processing submitted entry data.
 *
 * @throws LogicException When a repository-backed validation is called without a player repository.
 */
final class Tournament_Entry_Input_Validator {

    public private(set) bool $error             = false;
    public private(set) array $err_flds         = [];
    public private(set) array $err_msgs         = [];
    public private(set) array $err_codes        = [];
    public private(set) array $err_context      = [];
    public private(set) array $err_statuses     = [];
    public private(set) ?int $status            = null;
    public private(set) ?string $msg            = null;
    public private(set) array $validated_events = [];

    /**
     * Initialises the instance with an optional player repository.
     *
     * @param Player_Repository_Interface|null    $player_repository Optional repository used to access player data.
     * @param Player_Roster_Policy_Interface|null $roster_policy Player roster policy dependency, or null if not provided.
     */
    public function __construct(
        private readonly ?Player_Repository_Interface $player_repository = null,
        private readonly ?Player_Roster_Policy_Interface $roster_policy = null,
    ) {
    }

    /**
     * Verifies that the current user is logged in before allowing an entry submission.
     *
     * Adds a validation error when the user is not authenticated.
     *
     * @param Current_User_Interface $current_user Current user port.
     *
     * @return self Current instance for method chaining.
     */
    public function logged_in_entry( Current_User_Interface $current_user ): self {
        if ( $current_user->id() <= 0 ) {
            $this->add_error( 'clubId', Tournament_Error::MUST_BE_LOGGED_IN_TO_ENTER );
        }
        return $this;
    }

    /**
     * Validates that a club membership selection has been provided.
     *
     * @param string|null $club_id Identifier of the club the user is a member of.
     *
     * @return self Current instance after validation.
     */
    public function club_membership( ?string $club_id ): self {
        if ( empty( $club_id ) ) {
            $this->add_error( 'clubId', Tournament_Error::CLUB_MEMBERSHIP_REQUIRED );
        }
        return $this;
    }

    /**
     * Validates selected event entries against optional availability and entry limit constraints.
     *
     * @param array      $events Selected event entries keyed by event identifier.
     * @param int|null   $max_entries Optional maximum number of events that may be entered.
     * @param array|null $allowed_event_ids Optional list of event identifiers available for entry.
     *
     * @return self Returns the current instance after validation.
     */
    public function events_entry( array $events, ?int $max_entries = null, ?array $allowed_event_ids = null ): self {
        $this->validated_events = [];
        $error_field            = 'event';

        if ( empty( $events ) ) {
            $this->add_error( $error_field, Tournament_Error::EVENT_REQUIRED );
        } elseif ( null === $allowed_event_ids ) {
            $this->validated_events = $events;
        } else {
            $allowed_event_ids = array_map( 'intval', $allowed_event_ids );
            foreach ( $events as $event_key => $event_entry ) {
                $event_id = (int) $event_key;
                if ( $event_id < 1 || ! in_array( $event_id, $allowed_event_ids, true ) ) {
                    $this->add_error( $error_field, Tournament_Error::EVENTS_NOT_AVAILABLE );
                    continue;
                }
                $this->validated_events[ $event_key ] = $event_entry;
            }
        }

        if ( ! empty( $max_entries ) ) {
            $count = ! empty( $this->validated_events ) ? count( $this->validated_events ) : count( $events );
            if ( $count > $max_entries ) {
                $this->add_error( $error_field, Tournament_Error::TOO_MANY_EVENTS );
            }
        }

        return $this;
    }

    /**
     * Validates whether a partner is eligible for the specified event and records an error when eligibility fails.
     *
     * @param object $partner Partner object to validate.
     * @param object $event Event object used to determine eligibility.
     * @param int    $tournament_end_year Tournament end year used for age-based eligibility checks.
     * @param string $err_field Error field key used when adding an eligibility validation error.
     *
     * @return self Current instance for method chaining.
     */
    public function partner_eligibility( object $partner, object $event, int $tournament_end_year, string $err_field ): self {
        $result = Event_Eligibility_Policy::check( $partner, $event, $tournament_end_year );
        if ( ! $result->is_eligible() ) {
            $message = match ( $result->get_reason() ) {
                Event_Eligibility_Result::REASON_NO_AGE_SPECIFIED => Tournament_Error::PARTNER_NO_AGE,
                Event_Eligibility_Result::REASON_TOO_YOUNG        => Tournament_Error::PARTNER_TOO_YOUNG,
                Event_Eligibility_Result::REASON_TOO_OLD          => Tournament_Error::PARTNER_TOO_OLD,
                default                                           => Tournament_Error::PARTNER_NOT_ELIGIBLE,
            };
            $this->add_error( $err_field, $message );
        }

        return $this;
    }

    /**
     * Validates that the tournament is open for entries.
     *
     * @param object                 $tournament   Tournament object containing closing date and status details.
     * @param Current_User_Interface $current_user Current user port.
     *
     * @return self Current instance after validation errors have been recorded if applicable.
     */
    public function tournament_open( object $tournament, Current_User_Interface $current_user ): self {
        $error_field = 'tournament';
        if ( empty( $tournament->date_closing ) ) {
            $this->add_error( $error_field, Tournament_Error::CLOSE_DATE_NOT_SET );
        } elseif ( ! $tournament->is_open && ! $tournament->is_closed && ! ( $tournament->is_withdrawal ?? false ) && ( ! $current_user->can( 'manage_racketmanager' ) || ! $tournament->is_started ) ) {
            $this->add_error( $error_field, Tournament_Error::NOT_OPEN_FOR_ENTRIES );
        }
        return $this;
    }

    /**
     * Validates and sets the season selection state.
     *
     * @param string|null $season Selected season identifier to validate.
     * @param array|null  $seasons Available seasons keyed by season identifier.
     *
     * @return self Current instance for method chaining.
     */
    public function season_set( ?string $season, ?array $seasons ): self {
        $error_field = 'season';
        if ( empty( $season ) ) {
            $this->add_error( $error_field, Tournament_Error::SEASON_REQUIRED );
        } elseif ( empty( $seasons ) ) {
            $this->add_error( $error_field, Tournament_Error::NO_SEASONS_FOUND );
        } elseif ( empty( $seasons[ $season ] ) ) {
            $this->add_error( $error_field, Tournament_Error::SEASON_NOT_FOUND );
        }
        return $this;
    }

    /**
     * Validates that a telephone number has been provided and records an error when it is missing.
     *
     * @param string|null $telephone Telephone number to validate.
     * @param string|null $field_ref Optional field reference used to distinguish the error field.
     * @param bool        $field_ref_override Whether to use the field reference as the full error field name.
     *
     * @return self Returns the current instance.
     */
    public function telephone( ?string $telephone, ?string $field_ref = null, bool $field_ref_override = false ): self {
        $err_field = 'contactno';
        if ( $field_ref_override ) {
            $err_field = (string) $field_ref;
        } elseif ( $field_ref ) {
            $err_field .= '-' . $field_ref;
        }
        if ( empty( $telephone ) ) {
            $this->add_error( $err_field, Tournament_Error::TELEPHONE_REQUIRED );
        }
        return $this;
    }

    /**
     * Validates an email address and adds an error if it is required, missing, or already assigned to another player.
     *
     * @param string|null $email Email address to validate.
     * @param int|null    $player_id Optional player ID to exclude from duplicate email validation.
     * @param bool        $email_required Whether the email address is required.
     * @param string|null $field_ref Optional field reference used to build the error field key.
     * @param bool        $field_ref_override Whether to use the field reference as the full error field key.
     *
     * @return self Current instance after validation.
     * @throws LogicException If the player repository is not set.
     */
    public function email( ?string $email, ?int $player_id = null, bool $email_required = true, ?string $field_ref = null, bool $field_ref_override = false ): self {
        $err_field = 'contactemail';
        if ( $field_ref_override ) {
            $err_field = (string) $field_ref;
        } elseif ( $field_ref ) {
            $err_field .= '-' . $field_ref;
        }

        if ( empty( $email ) ) {
            if ( $email_required ) {
                $this->add_error( $err_field, Tournament_Error::EMAIL_REQUIRED );
            }
            return $this;
        }
        if ( null === $this->player_repository ) {
            throw new LogicException( 'Player repository is required to validate email.' );
        }
        $player = $this->player_repository->find( $email, 'email' );
        if ( $player ) {
            $id = (int) ( $player->ID ?? $player->id ?? ( method_exists( $player, 'get_id' ) ? $player->get_id() : 0 ) );
            if ( $player_id !== $id ) {
                $name = $player->display_name ?? ( method_exists( $player, 'get_fullname' ) ? $player->get_fullname() : '' );
                $this->add_error( $err_field, Tournament_Error::EMAIL_USED_BY, null, [ 'name' => (string) $name ] );
            }
        }

        return $this;
    }

    /**
     * Validates an optional LTA Tennis Number for presence when required and uniqueness among players.
     *
     * @param int|null $btm LTA Tennis Number to validate.
     * @param int|null $player_id Optional player identifier to exclude from uniqueness checks.
     *
     * @return self Current instance after validation.
     * @throws LogicException If the player repository is not set.
     */
    public function btm( ?int $btm, ?int $player_id = null ): self {
        $btm_required = $this->roster_policy?->is_lta_number_required() ?? false;
        if ( empty( $btm ) ) {
            if ( $btm_required ) {
                $this->add_error( 'btm', Tournament_Error::LTA_NUMBER_REQUIRED );
            }
            return $this;
        }
        if ( null === $this->player_repository ) {
            throw new LogicException( 'Player repository is required to validate btm.' );
        }
        $player = $this->player_repository->find( $btm, 'btm' );
        if ( $player ) {
            $id = (int) ( $player->ID ?? $player->id ?? ( method_exists( $player, 'get_id' ) ? $player->get_id() : 0 ) );
            if ( $player_id !== $id ) {
                $name = $player->display_name ?? ( method_exists( $player, 'get_fullname' ) ? $player->get_fullname() : '' );
                $this->add_error( 'btm', Tournament_Error::LTA_NUMBER_USED_BY, null, [ 'name' => (string) $name ] );
            }
        }

        return $this;
    }

    /**
     * Validates that a player ID is provided and resolves to an existing player.
     *
     * @param int|null $player_id Player identifier to validate.
     *
     * @return self Current instance after validation.
     * @throws LogicException If the player repository is not set.
     */
    public function player( ?int $player_id ): self {
        if ( empty( $player_id ) ) {
            $this->add_error( 'contactno', Tournament_Error::PLAYER_ID_REQUIRED, 404 );
            return $this;
        }
        if ( null === $this->player_repository ) {
            throw new LogicException( 'Player repository is required to validate player.' );
        }
        $player = $this->player_repository->find( $player_id );
        if ( ! $player ) {
            $this->add_error( 'contactno', Tournament_Error::PLAYER_NOT_FOUND, 404 );
        }

        return $this;
    }

    /**
     * Validates that the entry acceptance value confirms agreement to the rules.
     *
     * @param bool $acceptance Whether the rules have been accepted.
     *
     * @return self The current instance for method chaining.
     */
    public function entry_acceptance( bool $acceptance ): self {
        if ( empty( $acceptance ) ) {
            $this->add_error( 'acceptance', Tournament_Error::RULES_NOT_ACCEPTED );
        }
        return $this;
    }

    /**
     * Adds an error indicating that the specified event could not be found.
     *
     * @return self Current instance for method chaining.
     */
    public function event(): self {
        $this->add_error( 'event', Tournament_Error::EVENT_ID_NOT_FOUND, 404 );
        return $this;
    }

    /**
     * Sets the message value.
     *
     * @param string|null $msg Message value to assign, or null to clear it.
     *
     * @return self Current instance for method chaining.
     */
    public function set_message( ?string $msg ): self {
        $this->msg = $msg;
        return $this;
    }


    /**
     * Marks the instance as an error response and optionally sets an error message.
     *
     * @param string|null $message Optional error message to store.
     * @param int         $status HTTP status code associated with the error.
     *
     * @return self The current instance.
     */
    public function mark_error( ?string $message = null, int $status = 400 ): self {
        $this->error  = true;
        $this->status = $status;
        if ( null !== $message ) {
            $this->msg = $message;
        }
        return $this;
    }

    /**
     * Imports multiple field errors with their corresponding messages and status code.
     *
     * @param array $fields Field identifiers to register as errors.
     * @param array $messages Error messages corresponding to the field identifiers by index.
     * @param int   $status HTTP status code to associate with the imported errors.
     *
     * @return self Current instance for method chaining.
     */
    public function import_errors( array $fields, array $messages, int $status = 400 ): self {
        foreach ( $fields as $index => $field ) {
            $this->add_error( (string) $field, (string) ( $messages[ $index ] ?? '' ), $status );
        }
        if ( empty( $fields ) ) {
            $this->mark_error( null, $status );
        }
        return $this;
    }

    /**
     * Records an error for the specified field and updates the current error status.
     *
     * @param string $field Field associated with the error.
     * @param string $message Error message describing the issue.
     * @param int    $status HTTP or application status code for the error.
     *
     * @return void
     */
    public function set_errors( string $field, string $message, int $status = 400 ): void {
        $this->error         = true;
        $this->err_flds[]    = $field;
        $this->err_msgs[]    = $message;
        $this->err_codes[]   = null;
        $this->err_context[] = [];
        $this->err_statuses[ array_key_last( $this->err_flds ) ] = $status;
        $this->status = $status;
    }

    /**
     * Adds an error for the specified field; a Tournament_Error is recorded as a code, a string as legacy text.
     *
     * @param string                  $field   Field associated with the error.
     * @param Tournament_Error|string $error   Error code, or legacy message text.
     * @param int|null                $status  Optional status code to associate with the error.
     * @param array                   $context Scalar context for the presenter.
     *
     * @return self Current instance for method chaining.
     */
    public function add_error( string $field, Tournament_Error|string $error, ?int $status = null, array $context = [] ): self {
        $this->error         = true;
        $this->err_flds[]    = $field;
        $this->err_msgs[]    = $error instanceof Tournament_Error ? $error->value : $error;
        $this->err_codes[]   = $error instanceof Tournament_Error ? $error->value : null;
        $this->err_context[] = $context;
        if ( null !== $status ) {
            $index                        = array_key_last( $this->err_flds );
            $this->err_statuses[ $index ] = $status;
            $this->status                 = $status;
        }

        return $this;
    }

    /**
     * Imports the errors of a validation exception, keeping codes and context and marking legacy text.
     *
     * @param Validation_Failed_Exception $e Exception raised by a service.
     *
     * @return self Current instance for method chaining.
     */
    public function import_exception( Validation_Failed_Exception $e ): self {
        $status = $e->getCode() ?: 400;
        foreach ( array_keys( $e->errors ) as $field ) {
            $code = Tournament_Error::tryFrom( (string) ( $e->codes[ $field ] ?? '' ) );
            $this->add_error( (string) $field, $code ?? (string) $e->errors[ $field ], $status, $e->contexts[ $field ] ?? [] );
        }

        return $this;
    }

    /**
     * Retrieves the error codes, null for legacy text errors.
     *
     * @return array Error codes.
     */
    public function get_error_codes(): array {
        return $this->err_codes;
    }

    /**
     * Retrieves the scalar context per error.
     *
     * @return array Error context.
     */
    public function get_error_context(): array {
        return $this->err_context;
    }

    /**
     * Determines whether the instance currently has errors.
     *
     * @return bool True if errors are present, otherwise false.
     */
    public function has_errors(): bool {
        return $this->error;
    }

    /**
     * Retrieves the fields associated with the current errors.
     *
     * @return array Error field data.
     */
    public function get_error_fields(): array {
        return $this->err_flds;
    }

    /**
     * Retrieves the messages associated with the current errors.
     *
     * @return array Error message data.
     */
    public function get_error_messages(): array {
        return $this->err_msgs;
    }

    /**
     * Retrieves the statuses associated with the current errors.
     *
     * @return array Error status data.
     */
    public function get_error_statuses(): array {
        return $this->err_statuses;
    }

    /**
     * Retrieves the current status code.
     *
     * @return int Current status code, or 400 if no status has been set.
     */
    public function get_status(): int {
        return $this->status ?? 400;
    }

    /**
     * Retrieves the first error message, if one is available.
     *
     * @return string|null First error message, or null when no error messages exist.
     */
    public function get_first_error_message(): ?string {
        return $this->err_msgs[0] ?? null;
    }

    /**
     * Retrieves the current message.
     *
     * @return string|null Current message, or null if no message is set.
     */
    public function get_message(): ?string {
        return $this->msg;
    }

    /**
     * Retrieves the current result details, including error state, messages, fields, message text, and status code.
     *
     * @return stdClass Object containing the current detail data.
     */
    public function get_details(): stdClass {
        $details              = new stdClass();
        $details->error       = $this->error;
        $details->err_flds    = $this->err_flds;
        $details->err_msgs    = $this->err_msgs;
        $details->err_codes   = $this->err_codes;
        $details->err_context = $this->err_context;
        $details->msg         = $this->msg;
        if ( $this->error && empty( $this->status ) ) {
            $this->status = 400;
        }
        $details->status = $this->status;

        return $details;
    }
}
