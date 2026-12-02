<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

/**
 * Port interface for plan input validation operations.
 */
interface Plan_Validator_Interface {
    /**
     * Validate start time.
     *
     * @param string|null $start_time Start time string.
     * @return self
     */
    public function start_time( ?string $start_time ): self;

    /**
     * Validate number of courts available.
     *
     * @param int|null $num_courts_available Number of courts.
     * @return self
     */
    public function num_courts_available( ?int $num_courts_available ): self;

    /**
     * Validate time increment.
     *
     * @param string|null $time_increment Time increment string.
     * @return self
     */
    public function time_increment( ?string $time_increment ): self;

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
