<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Validators;

use Racketmanager\Application\Competition\Competition_Error;
use Racketmanager\Application\Competition\Ports\Plan_Validator_Interface;
use stdClass;

/**
 * Typed application input validator for competition/tournament plan operations.
 *
 * Keeps input validation at the application boundary, separate from response adaptation.
 */
final class Plan_Input_Validator implements Plan_Validator_Interface {

    /**
     * Whether validation failed.
     *
     * @var bool
     */
    private bool $error = false;

    /**
     * List of invalid field names.
     *
     * @var array<int, string>
     */
    private array $err_flds = [];

    /**
     * List of validation error messages.
     *
     * @var array<int, string>
     */
    private array $err_msgs = [];

    /**
     * HTTP response status.
     *
     * @var int|null
     */
    private ?int $status = null;

    /**
     * Validate start time.
     *
     * @param string|null $start_time Start time string.
     * @return self
     */
    public function start_time( ?string $start_time ): self {
        if ( empty( $start_time ) ) {
            $this->add_error( 'start_time', Competition_Error::START_TIME_MUST_BE_SPECIFIED );
        }

        return $this;
    }

    /**
     * Validate number of courts available.
     *
     * @param int|null $num_courts_available Number of courts.
     * @return self
     */
    public function num_courts_available( ?int $num_courts_available ): self {
        if ( empty( $num_courts_available ) ) {
            $this->add_error( 'numCourtsAvailable', Competition_Error::COURTS_AVAILABLE_REQUIRED );
        }

        return $this;
    }

    /**
     * Validate time increment.
     *
     * @param string|null $time_increment Time increment string.
     * @return self
     */
    public function time_increment( ?string $time_increment ): self {
        if ( empty( $time_increment ) ) {
            $this->add_error( 'timeIncrement', Competition_Error::TIME_INCREMENT_MUST_BE_SPECIFIED );
        }

        return $this;
    }

    /**
     * Record a field-level validation error.
     *
     * @param string            $field   Error field name.
     * @param Competition_Error $error Error code.
     * @param int|null          $status  HTTP status code (default 400).
     */
    private function add_error( string $field, Competition_Error $error, ?int $status = 400 ): void {
        $this->error      = true;
        $this->err_flds[] = $field;
        $this->err_msgs[] = $error->value;
        if ( null === $this->status && null !== $status ) {
            $this->status = $status;
        }
    }

    /**
     * Whether validation has errors.
     *
     * @return bool
     */
    public function has_errors(): bool {
        return $this->error;
    }

    /**
     * Get error messages.
     *
     * @return array<int, string>
     */
    public function get_error_messages(): array {
        return $this->err_msgs;
    }

    /**
     * Get first error message.
     *
     * @return string|null
     */
    public function get_first_error_message(): ?string {
        return $this->err_msgs[0] ?? null;
    }

    /**
     * Get error field names.
     *
     * @return array<int, string>
     */
    public function get_error_fields(): array {
        return $this->err_flds;
    }

    /**
     * Get HTTP status code.
     *
     * @return int
     */
    public function get_status(): int {
        return $this->status ?? 400;
    }

    /**
     * Get validation result details object for API/boundary responses.
     *
     * The top-level `msg` is intentionally null: summary messages belong to the calling adapter.
     *
     * @return object
     */
    public function get_details(): object {
        $details           = new stdClass();
        $details->error    = $this->error;
        $details->err_flds = $this->err_flds;
        $details->err_msgs = $this->err_msgs;
        $details->msg      = null;
        $details->status   = $this->error ? ( $this->status ?? 400 ) : null;

        return $details;
    }
}
