<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture;

use InvalidArgumentException;

/**
 * Represents an immutable permission decision for accessing or creating a result entry.
 *
 * Encapsulates whether the operation is permitted, the HTTP status code to return,
 * an optional top-level message, and validation or permission error details for
 * denied decisions.
 */
final readonly class Result_Entry_Permission {
    /**
     * Initialise a permission result instance.
     *
     * @param bool        $is_permitted Whether the action is permitted.
     * @param int         $status Response status code.
     * @param string|null $message Optional response message.
     * @param array       $error_messages List of error messages.
     * @param array       $error_fields List of fields associated with errors.
     *
     * @return void
     */
    private function __construct(
        public bool $is_permitted,
        public int $status = 200,
        public ?string $message = null,
        public array $error_messages = [],
        public array $error_fields = []
    ) {
    }

    /**
     * Create a granted permission instance.
     *
     * @return self
     */
    public static function permitted(): self {
        return new self( true, 200 );
    }

    /**
     * Create a denied permission result with an HTTP error status.
     *
     * @param string $message Error message describing why permission was denied.
     * @param int    $status HTTP error status code.
     * @param array  $error_fields Fields associated with the permission error.
     *
     * @return self Denied permission result.
     * @throws InvalidArgumentException If the status code is not an HTTP error status.
     */
    public static function denied( string $message, int $status = 403, array $error_fields = [] ): self {
        if ( $status < 400 || $status >= 600 ) {
            throw new InvalidArgumentException( 'A denied permission must use an HTTP error status.' );
        }

        return new self(
            is_permitted: false,
            status: $status,
            message: $message,
            error_messages: [ $message ],
            error_fields: $error_fields
        );
    }

    /**
     * Whether result entry is allowed.
     */
    public function is_permitted(): bool {
        return $this->is_permitted;
    }

    /**
     * Whether result entry is denied.
     */
    public function is_denied(): bool {
        return ! $this->is_permitted;
    }

    /**
     * Get HTTP response status code.
     */
    public function get_status(): int {
        return $this->status;
    }

    /**
     * Get top-level message.
     */
    public function get_message(): ?string {
        return $this->message;
    }

    /**
     * Get error messages list.
     */
    public function get_error_messages(): array {
        return $this->error_messages;
    }

    /**
     * Get error fields list.
     */
    public function get_error_fields(): array {
        return $this->error_fields;
    }
}
