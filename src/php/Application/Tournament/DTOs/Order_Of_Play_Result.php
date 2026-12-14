<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\DTOs;

use Racketmanager\Application\Fixture\DTO\Fixture_Presentation_Row;

/**
 * Order of play query result.
 */
final readonly class Order_Of_Play_Result {
    /**
     * Constructor.
     *
     * @param array<string, mixed>                 $finals_order  Finals order.
     * @param string                               $template      Template suffix.
     * @param string|null                          $error_message Error message.
     * @param array<int, Fixture_Presentation_Row> $fixtures      Assembled fixture rows keyed by id.
     */
    public function __construct(
        public array $finals_order = [],
        public string $template = '',
        public ?string $error_message = null,
        public array $fixtures = []
    ) {}

    /**
     * Build an error result.
     *
     * @param string $message Error message.
     *
     * @return self
     */
    public static function error( string $message ): self {
        return new self( error_message: $message );
    }

    /**
     * Whether the result is an error.
     *
     * @return bool
     */
    public function is_error(): bool {
        return null !== $this->error_message;
    }
}
