<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance\Ports;

/**
 * Port interface for finance input validation operations.
 */
interface Finance_Validator_Interface {
    /**
     * Validate modal name.
     *
     * @param string|null $modal       Modal name.
     * @param string      $error_field Error field name.
     * @return self
     */
    public function modal( ?string $modal, string $error_field = 'purchaseOrder' ): self;

    /**
     * Validate status.
     *
     * @param string|null $status Status.
     * @return self
     */
    public function status( ?string $status ): self;

    /**
     * Validate ID comparison.
     *
     * @param int|string|null $passed      Passed ID value.
     * @param int|string|null $original    Original ID value.
     * @param string          $error_field Error field name.
     * @return self
     */
    public function compare( int|string|null $passed, int|string|null $original, string $error_field = 'compare' ): self;

    /**
     * Validate competition.
     *
     * @param int|string|null $competition Competition ID.
     * @param bool            $exists      Whether to verify existence.
     * @return self
     */
    public function competition( int|string|null $competition, bool $exists = true ): self;

    /**
     * Validate season.
     *
     * @param string|null $season Season name/year.
     * @return self
     */
    public function season( ?string $season ): self;

    /**
     * Validate date and date ordering.
     *
     * @param string|null $date      Date string.
     * @param string|null $type      Date type label.
     * @param string|null $prev_date Previous date string.
     * @param string|null $prev_type Previous date type label.
     * @return self
     */
    public function date( ?string $date, ?string $type = null, ?string $prev_date = null, ?string $prev_type = null ): self;

    /**
     * Whether validation has errors.
     *
     * @return bool
     */
    public function has_errors(): bool;

    /**
     * Get error messages.
     *
     * @return array<int, string>
     */
    public function get_error_messages(): array;

    /**
     * Get scalar context per error.
     *
     * @return array<int, array<string, scalar|null>>
     */
    public function get_error_context(): array;

    /**
     * Get first error message.
     *
     * @return string|null
     */
    public function get_first_error_message(): ?string;

    /**
     * Get error field names.
     *
     * @return array<int, string>
     */
    public function get_error_fields(): array;

    /**
     * Get HTTP status code.
     *
     * @return int
     */
    public function get_status(): int;

    /**
     * Get validation result details object for API/boundary responses.
     *
     * @return object
     */
    public function get_details(): object;
}
