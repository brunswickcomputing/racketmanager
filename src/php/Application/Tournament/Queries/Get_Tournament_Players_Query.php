<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

/**
 * Represents a normalised query for retrieving tournament players.
 *
 * Encapsulates optional tournament and player identifiers resolved from
 * shortcode attributes, query variables, or request data. Identifiers may be
 * numeric IDs or non-empty string values, with empty or invalid input
 * normalised to null.
 *
 * The factory method resolves tournament identifiers from the available
 * request sources and resolves player identifiers through the request context
 * after decoding and sanitising player slug input where applicable.
 */
final readonly class Get_Tournament_Players_Query {
    /**
     * Initialises the object with optional tournament and player identifiers.
     *
     * @param int|string|null $tournament_id Tournament identifier.
     * @param int|string|null $player_id Player identifier.
     *
     * @return void
     */
    public function __construct(
        public int|string|null $tournament_id = null,
        public int|string|null $player_id = null
    ) {}
}
