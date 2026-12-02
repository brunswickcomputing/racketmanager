<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance\Validators;

use Racketmanager\Application\Competition\Ports\Competition_Service_Interface;
use Racketmanager\Application\Finance\Ports\Finance_Validator_Interface;
use stdClass;
use Throwable;

/**
 * Typed application input validator for finance operations.
 *
 * Keeps input validation at the application boundary, separate from response adaptation.
 */
final class Finance_Input_Validator implements Finance_Validator_Interface {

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
     * Constructor.
     *
     * @param Competition_Service_Interface|null $competition_service Competition service port.
     */
    public function __construct(
        private readonly ?Competition_Service_Interface $competition_service = null,
    ) {
    }

    /**
     * Validate modal name.
     *
     * @param string|null $modal       Modal name.
     * @param string      $error_field Error field name.
     * @return self
     */
    public function modal( ?string $modal, string $error_field = 'purchaseOrder' ): self {
        if ( empty( $modal ) ) {
            $this->add_error( $error_field, __( 'Modal name not supplied', 'racketmanager' ) );
        }

        return $this;
    }

    /**
     * Validate status.
     *
     * @param string|null $status Status.
     * @return self
     */
    public function status( ?string $status ): self {
        if ( empty( $status ) ) {
            $this->add_error( 'status', __( 'Status must be set', 'racketmanager' ) );
        }

        return $this;
    }

    /**
     * Validate ID comparison.
     *
     * @param int|string|null $passed      Passed ID value.
     * @param int|string|null $original    Original ID value.
     * @param string          $error_field Error field name.
     * @return self
     */
    public function compare( int|string|null $passed, int|string|null $original, string $error_field = 'compare' ): self {
        if ( empty( $passed ) ) {
            $this->add_error( $error_field, __( 'New value not found', 'racketmanager' ) );
        } elseif ( empty( $original ) ) {
            $this->add_error( $error_field, __( 'Original value not found', 'racketmanager' ) );
        } elseif ( $passed !== $original ) {
            $this->add_error( $error_field, __( 'Passed values do not match', 'racketmanager' ) );
        }

        return $this;
    }

    /**
     * Validate competition.
     *
     * @param int|string|null $competition Competition ID.
     * @param bool            $exists      Whether to verify existence.
     * @return self
     */
    public function competition( int|string|null $competition, bool $exists = true ): self {
        $error_field = 'competition';
        if ( empty( $competition ) ) {
            $this->add_error( $error_field, __( 'Competition not specified', 'racketmanager' ), 404 );
        } else {
            $found = null;
            try {
                if ( $this->competition_service ) {
                    $found = is_numeric( $competition )
                        ? $this->competition_service->get_by_id( (int) $competition )
                        : $this->competition_service->get_competition( str_replace( '-', ' ', (string) $competition ), 'name' );
                }
            } catch ( Throwable ) {
                $found = null;
            }

            if ( ! $found && $exists ) {
                $this->add_error( $error_field, __( 'Competition not found', 'racketmanager' ), 404 );
            } elseif ( $found && ! $exists ) {
                $this->add_error( $error_field, __( 'Competition already found', 'racketmanager' ) );
            }
        }

        return $this;
    }

    /**
     * Validate season.
     *
     * @param string|null $season Season name/year.
     * @return self
     */
    public function season( ?string $season ): self {
        if ( empty( $season ) || '' === trim( $season ) ) {
            $this->add_error( 'season', __( 'Season is required', 'racketmanager' ) );
        }

        return $this;
    }

    /**
     * Validate date and date ordering.
     *
     * @param string|null $date      Date string.
     * @param string|null $type      Date type label.
     * @param string|null $prev_date Previous date string.
     * @param string|null $prev_type Previous date type label.
     * @return self
     */
    public function date( ?string $date, ?string $type = null, ?string $prev_date = null, ?string $prev_type = null ): self {
        $field_suffix = $type ? '_' . $type : '';
        $error_field  = 'date' . $field_suffix;

        if ( empty( $date ) ) {
            $error_message = $type
                ? ucfirst( $type ) . ' ' . __( 'date must be set', 'racketmanager' )
                : __( 'Date must be set', 'racketmanager' );
            $this->add_error( $error_field, $error_message );
        } elseif ( ! empty( $prev_date ) && $date <= $prev_date ) {
            $error_message = sprintf(
                // translators: %1$s is the date, %2$s is the previous date.
                __( '%1$s date must be after %2$s date', 'racketmanager' ),
                ucfirst( (string) $type ),
                (string) $prev_type
            );
            $this->add_error( $error_field, $error_message );
        }

        return $this;
    }

    /**
     * Record a field-level validation error.
     *
     * @param string   $field   Error field name.
     * @param string   $message Error message.
     * @param int|null $status  HTTP status code (default 400).
     */
    private function add_error( string $field, string $message, ?int $status = 400 ): void {
        $this->error      = true;
        $this->err_flds[] = $field;
        $this->err_msgs[] = $message;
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
