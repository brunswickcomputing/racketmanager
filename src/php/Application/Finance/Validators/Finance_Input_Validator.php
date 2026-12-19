<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance\Validators;

use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Finance\Finance_Error;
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
     * List of validation error codes.
     *
     * @var array<int, string>
     */
    private array $err_msgs = [];

    /**
     * Scalar context per error, parallel to the codes.
     *
     * @var array<int, array<string, scalar|null>>
     */
    private array $err_context = [];

    /**
     * HTTP response status.
     *
     * @var int|null
     */
    private ?int $status = null;

    /**
     * Constructor.
     *
     * @param Competition_Lookup_Interface|null $competition_service Competition service port.
     */
    public function __construct(
        private readonly ?Competition_Lookup_Interface $competition_service = null,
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
            $this->add_error( $error_field, Finance_Error::MODAL_NOT_SUPPLIED );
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
            $this->add_error( 'status', Finance_Error::STATUS_REQUIRED );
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
            $this->add_error( $error_field, Finance_Error::NEW_VALUE_NOT_FOUND );
        } elseif ( empty( $original ) ) {
            $this->add_error( $error_field, Finance_Error::ORIGINAL_VALUE_NOT_FOUND );
        } elseif ( $passed !== $original ) {
            $this->add_error( $error_field, Finance_Error::VALUES_DO_NOT_MATCH );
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
            $this->add_error( $error_field, Finance_Error::COMPETITION_NOT_SPECIFIED, 404 );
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
                $this->add_error( $error_field, Finance_Error::COMPETITION_NOT_FOUND, 404 );
            } elseif ( $found && ! $exists ) {
                $this->add_error( $error_field, Finance_Error::COMPETITION_ALREADY_FOUND );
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
            $this->add_error( 'season', Finance_Error::SEASON_REQUIRED );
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
            if ( $type ) {
                $this->add_error( $error_field, Finance_Error::TYPED_DATE_REQUIRED, 400, array( 'type' => $type ) );
            } else {
                $this->add_error( $error_field, Finance_Error::DATE_REQUIRED );
            }
        } elseif ( ! empty( $prev_date ) && $date <= $prev_date ) {
            $this->add_error(
                $error_field,
                Finance_Error::DATE_ORDER,
                400,
                array(
                    'type'      => (string) $type,
                    'prev_type' => (string) $prev_type,
                )
            );
        }

        return $this;
    }

    /**
     * Record a field-level validation error.
     *
     * @param string        $field   Error field name.
     * @param Finance_Error $error   Error code.
     * @param int|null      $status  HTTP status code (default 400).
     * @param array         $context Scalar context for the presenter.
     */
    private function add_error( string $field, Finance_Error $error, ?int $status = 400, array $context = [] ): void {
        $this->error         = true;
        $this->err_flds[]    = $field;
        $this->err_msgs[]    = $error->value;
        $this->err_context[] = $context;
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
     * Get scalar context per error.
     *
     * @return array<int, array<string, scalar|null>>
     */
    public function get_error_context(): array {
        return $this->err_context;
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
        $details              = new stdClass();
        $details->error       = $this->error;
        $details->err_flds    = $this->err_flds;
        $details->err_msgs    = $this->err_msgs;
        $details->err_context = $this->err_context;
        $details->msg         = null;
        $details->status      = $this->error ? ( $this->status ?? 400 ) : null;

        return $details;
    }
}
