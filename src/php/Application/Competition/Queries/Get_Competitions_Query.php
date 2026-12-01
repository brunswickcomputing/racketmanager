<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

/**
 * Immutable query object containing normalised criteria for retrieving competitions.
 *
 * Represents optional competition filters such as type, age group, and associated user ID.
 * Values may be provided directly through construction or resolved from shortcode attributes,
 * query variables, and request data using the factory method.
 */
final readonly class Get_Competitions_Query {
    /**
     * Initialises a new instance with optional type, age group, and user identifier values.
     *
     * @param string|null $type The type value, or null if unspecified.
     * @param string|null $age_group The age group value, or null if unspecified.
     * @param int|null    $user_id The user identifier, or null if unspecified.
     *
     * @return void
     */
    public function __construct(
        public ?string $type,
        public ?string $age_group = null,
        public ?int $user_id = null
    ) {}
}
