<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Validators;

use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Validator_Interface;
use Racketmanager\Domain\Value_Objects\Date_Range;
use stdClass;
use Throwable;

/**
 * Validates tournament input values and collects validation failures.
 *
 * Provides fluent validation methods for required tournament fields such as
 * name, competition, season, venue, grade, entry limits, and dates. Validation
 * failures are recorded as field identifiers and localised error messages, with
 * an optional HTTP-style status code for failures that should influence a
 * response status.
 *
 * The validator can optionally use a competition service to confirm that a
 * supplied competition identifier or name resolves to an existing competition.
 * If no competition service is supplied, competition validation is limited to
 * checking that a value was provided.
 *
 * Instances maintain their validation state internally and expose read methods
 * for checking whether errors exist, retrieving error fields and messages,
 * obtaining the first error message, reading the status code, or exporting the
 * complete validation details as an object.
 *
 * @implements Tournament_Validator_Interface
 */
final class Tournament_Input_Validator implements Tournament_Validator_Interface {

    public private(set) bool $error     = false;
    public private(set) array $err_flds = [];
    public private(set) array $err_msgs = [];
    public private(set) ?int $status    = null;
    public private(set) ?string $msg    = null;

    /**
     * Initialises the instance with an optional competition service dependency.
     *
     * @param Competition_Lookup_Interface|null      $competition_lookup Optional competition lookup.
     * @param Competition_Event_Query_Interface|null $competition_event Optional competition event query.
     *
     * @return void
     */
    public function __construct(
        private readonly ?Competition_Lookup_Interface $competition_lookup = null,
        private readonly ?Competition_Event_Query_Interface $competition_event = null,
    ) {
    }

    /**
     * Creates an instance initialised with the provided validation errors and status details.
     *
     * @param array       $err_flds Error fields associated with the validation result.
     * @param array       $err_msgs Error messages associated with the validation result.
     * @param int|null    $status Optional status code for the validation result.
     * @param bool|null   $error Optional explicit error state. When null, the error state is inferred from the provided values.
     * @param string|null $msg Optional general message for the validation result.
     *
     * @return self Initialized validator instance.
     */
    public static function from_errors(
        array $err_flds = [],
        array $err_msgs = [],
        ?int $status = null,
        ?bool $error = null,
        ?string $msg = null
    ): self {
        $validator           = new self();
        $validator->error    = $error ?? ( ! empty( $err_flds ) || ! empty( $err_msgs ) || ( null !== $status && $status >= 400 ) || null !== $msg );
        $validator->err_flds = $err_flds;
        $validator->err_msgs = $err_msgs;
        $validator->status   = $status;
        $validator->msg      = $msg;

        return $validator;
    }

    /**
     * Validates the tournament name and records an error when it is not specified.
     *
     * @param string|null $name Tournament name to validate.
     *
     * @return self Current instance.
     */
    public function name( ?string $name ): self {
        if ( empty( $name ) ) {
            $this->add_error( 'tournamentName', __( 'Name must be specified', 'racketmanager' ) );
        }
        return $this;
    }

    /**
     * Validates that a competition is specified and can be found when a competition service is available.
     *
     * @param int|string|null $competition Competition identifier or name to validate.
     *
     * @return self Current instance.
     */
    public function competition( int|string|null $competition ): self {
        if ( empty( $competition ) ) {
            $this->add_error( 'competition', __( 'Competition not specified', 'racketmanager' ), 404 );
            return $this;
        }

        if ( $this->competition_lookup ) {
            try {
                $comp = is_numeric( $competition )
                    ? $this->competition_lookup->get_by_id( (int) $competition )
                    : $this->competition_lookup->get_competition( str_replace( '-', ' ', (string) $competition ), 'name' );
            } catch ( Throwable ) {
                $comp = null;
            }

            if ( ! $comp ) {
                $this->add_error( 'competition', __( 'Competition not found', 'racketmanager' ), 404 );
            }
        }

        return $this;
    }

    /**
     * Validates that a season value has been provided.
     *
     * @param string|null $season Season value to validate.
     *
     * @return self Current instance for method chaining.
     */
    public function season( ?string $season ): self {
        if ( empty( $season ) ) {
            $this->add_error( 'season', __( 'Season is required', 'racketmanager' ), 400 );
        }
        return $this;
    }

    /**
     * Validates that a venue identifier has been provided.
     *
     * @param int|null $venue Venue identifier to validate.
     *
     * @return self Current instance for method chaining.
     */
    public function venue( ?int $venue ): self {
        if ( empty( $venue ) ) {
            $this->add_error( 'venue', __( 'Venue is required', 'racketmanager' ) );
        }
        return $this;
    }

    /**
     * Validates that a grade value has been specified.
     *
     * @param string|null $grade Grade value to validate.
     *
     * @return self Current instance for method chaining.
     */
    public function grade( ?string $grade ): self {
        if ( empty( $grade ) ) {
            $this->add_error( 'grade', __( 'Grade must be specified', 'racketmanager' ) );
        }
        return $this;
    }

    /**
     * Validates that the maximum number of entries has been set.
     *
     * @param int|null $num_entries Maximum number of entries to validate.
     *
     * @return self Current instance for method chaining.
     */
    public function num_entries( ?int $num_entries ): self {
        if ( empty( $num_entries ) ) {
            $this->add_error( 'num_entries', __( 'Maximum number of entries must be set', 'racketmanager' ) );
        }
        return $this;
    }

    /**
     * Validates that all selected entry events belong to the tournament's competition and season.
     *
     * An empty array is allowed (indicates deliberate selection of no events). Null is ignored (absent input).
     *
     * @param array|null      $entry_events Array of event IDs or null if not submitted.
     * @param int|string|null $competition  Competition identifier.
     * @param string|null     $season       Season name.
     *
     * @return self Current instance for method chaining.
     */
    public function entry_events( ?array $entry_events, int|string|null $competition, ?string $season ): self {
        if ( null === $entry_events ) {
            return $this;
        }

        if ( empty( $this->competition_event ) || empty( $competition ) || empty( $season ) ) {
            $this->add_error( 'tournament_entry_events', __( 'Unable to validate entry events for this competition and season', 'racketmanager' ) );
            return $this;
        }

        try {
            $available_events = $this->competition_event->get_events_for_competition( $competition, $season );
        } catch ( Throwable ) {
            $this->add_error( 'tournament_entry_events', __( 'Unable to validate entry events for this competition and season', 'racketmanager' ) );
            return $this;
        }

        $available_ids = array_map( 'intval', array_column( $available_events, 'id' ) );

        foreach ( $entry_events as $event_id ) {
            if ( ! in_array( (int) $event_id, $available_ids, true ) ) {
                $this->add_error( 'tournament_entry_events', __( 'Invalid entry event selected', 'racketmanager' ) );
                break;
            }
        }

        return $this;
    }

    /**
     * Validates that a date is set and optionally occurs after a previous date.
     *
     * @param string|null $date Date value to validate.
     * @param string|null $type Optional date type used to identify the validation field and message.
     * @param string|null $prev_date Optional previous date value that the date must be after.
     * @param string|null $prev_type Optional previous date type used in the validation message.
     *
     * @return self Validator instance.
     */
    public function date( ?string $date, ?string $type = null, ?string $prev_date = null, ?string $prev_type = null ): self {
        $field_suffix = $type ? '_' . $type : '';
        $error_field  = 'date' . $field_suffix;

        if ( empty( $date ) ) {
            $error_message = $type
                ? ucfirst( $type ) . ' ' . __( 'date must be set', 'racketmanager' )
                : __( 'Date must be set', 'racketmanager' );
            $this->add_error( $error_field, $error_message );
        } elseif ( null === Date_Range::try_parse_date( $date ) ) {
            $error_message = $type
                ? ucfirst( $type ) . ' ' . __( 'date must be a valid date in Y-m-d format', 'racketmanager' )
                : __( 'Date must be a valid date in Y-m-d format', 'racketmanager' );
            $this->add_error( $error_field, $error_message );
        } elseif ( ! empty( $prev_date ) && $date <= $prev_date ) {
            // translators: %1$s is the date, %2$s is the previous date.
            $error_message = sprintf( __( '%1$s date must be after %2$s date', 'racketmanager' ), ucfirst( (string) $type ), (string) $prev_type );
            $this->add_error( $error_field, $error_message );
        }

        return $this;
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
     * Retrieves the fields associated with validation or processing errors.
     *
     * @return array Error field identifiers or details.
     */
    public function get_error_fields(): array {
        return $this->err_flds;
    }

    /**
     * Retrieves the stored error messages.
     *
     * @return array The error messages associated with the current instance.
     */
    public function get_error_messages(): array {
        return $this->err_msgs;
    }

    /**
     * Retrieves the current status value.
     *
     * @return int|null The current status, or null if no status has been set.
     */
    public function get_status(): ?int {
        return $this->status;
    }

    /**
     * Retrieves the first stored error message, if available.
     *
     * @return string|null The first error message, or null if no error messages are stored.
     */
    public function get_first_error_message(): ?string {
        return $this->err_msgs[0] ?? null;
    }

    /**
     * Retrieves the validation or processing details for the current instance.
     *
     * @return object An object containing the current error state, messages, fields, status, and message.
     */
    public function get_details(): object {
        $details           = new stdClass();
        $details->error    = $this->error;
        $details->err_flds = $this->err_flds;
        $details->err_msgs = $this->err_msgs;
        $details->msg      = $this->msg;
        $details->status   = $this->status;

        return $details;
    }

    /**
     * Records an error for the specified field and optionally sets the response status.
     *
     * @param string   $field The field associated with the error.
     * @param string   $message The error message to store.
     * @param int|null $status Optional status code to set if no status has been assigned.
     *
     * @return void
     */
    private function add_error( string $field, string $message, ?int $status = null ): void {
        $this->error      = true;
        $this->err_flds[] = $field;
        $this->err_msgs[] = $message;

        if ( null === $this->status && null !== $status ) {
            $this->status = $status;
        }
    }
}
