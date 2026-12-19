<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Club\DTOs;

/**
 * Result DTO returned by Get_Club_Role_Modal_Handler.
 */
final readonly class Club_Role_Modal_Result {
    /**
     * @param object|null $club_role Role assignment to display.
     * @param mixed       $modal Modal identifier.
     * @param string      $template Template name.
     * @param string|null $error_message Error code or message.
     * @param string|null $error_variant Alert variant.
     */
    public function __construct(
        public ?object $club_role = null,
        public mixed $modal = null,
        public string $template = '',
        public ?string $error_message = null,
        public ?string $error_variant = null
    ) {}

    /**
     * Create an error result.
     *
     * @param string      $message Error code or message.
     * @param string|null $error_variant Alert variant.
     * @return self
     */
    public static function error( string $message, ?string $error_variant = 'modal' ): self {
        return new self( error_message: $message, error_variant: $error_variant );
    }

    /**
     * Whether this result contains an error.
     *
     * @return bool
     */
    public function is_error(): bool {
        return null !== $this->error_message;
    }
}
