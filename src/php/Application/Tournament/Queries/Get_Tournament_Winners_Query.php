<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

/**
 * Represents the parameters used to query tournament winners.
 *
 * Encapsulates an optional tournament identifier and template name for winner
 * retrieval or rendering. Instances may be created directly or normalised from
 * shortcode attributes, query variables, and request parameters.
 */
final readonly class Get_Tournament_Winners_Query {
    /**
     * Initialises the instance with the tournament identifier and template.
     *
     * @param int|string|null $tournament_id Tournament identifier, or null when not specified.
     * @param string          $template Template name or content.
     *
     * @return void
     */
    public function __construct(
        public int|string|null $tournament_id = null,
        public string $template = ''
    ) {}
}
