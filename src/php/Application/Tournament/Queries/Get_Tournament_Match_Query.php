<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

/**
 * Represents normalised query data used to resolve a tournament match.
 *
 * Stores the optional tournament name, fixture identifier, and referrer after input
 * has been collected and normalised from attributes, query variables, and request
 * parameters. Tournament values are decoded from SEO slugs, match identifiers are
 * converted to integers when numeric, and blank values are treated as absent.
 */
final readonly class Get_Tournament_Match_Query {
    /**
     * Creates a new instance with optional tournament, fixture, and referrer context.
     *
     * @param string|null $tournament The tournament name or identifier.
     * @param int|null    $fixture_id The fixture identifier.
     * @param string|null $referrer The referrer value.
     *
     * @return void
     */
    public function __construct(
        public ?string $tournament = null,
        public ?int $fixture_id = null,
        public ?string $referrer = null
    ) {}
}
