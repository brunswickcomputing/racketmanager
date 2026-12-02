<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\DTOs;

/**
 * Result DTO returned by Get_League_Last_Five_Handler.
 */
final readonly class League_Last_Five_Result {
    /**
     * Initialises the instance with league, match, team, template, and error state data.
     *
     * @param object|null $league The league data object, or null when unavailable.
     * @param array       $matches The list of matches associated with the instance.
     * @param int|null    $team_id The team identifier, or null when not specified.
     * @param array       $team_titles The team title values keyed or ordered as required by the consumer.
     * @param string      $template The template name or content used for rendering.
     * @param string|null $error_message The error message, or null when there is no error.
     *
     * @return void
     */
    public function __construct(
        public ?object $league = null,
        public array $matches = [],
        public ?int $team_id = null,
        public array $team_titles = [],
        public string $template = '',
        public ?string $error_message = null
    ) {}

    /**
     * Creates an instance representing an error state with the given message.
     *
     * @param string $message The error message to store in the instance.
     *
     * @return self The created instance containing the error message.
     */
    public static function error( string $message ): self {
        return new self( error_message: $message );
    }

    /**
     * Determines whether the instance currently has an error message.
     *
     * @return bool True when an error message is set, false otherwise.
     */
    public function is_error(): bool {
        return null !== $this->error_message;
    }
}
