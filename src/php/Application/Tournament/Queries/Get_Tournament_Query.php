<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

/**
 * Represents normalised tournament query context derived from shortcode attributes,
 * request parameters, and WordPress query variables.
 *
 * Encapsulates the values needed to resolve and render tournament-related views,
 * including the selected tournament, template, tab, current post context, page name,
 * match day, team filter, and event filter. Input values are normalised where needed,
 * with tournament slugs decoded, numeric tournament identifiers cast to integers, and
 * user-provided tab and tournament request values sanitised.
 *
 * Use Tournament_Request_Parser::tournament() to build an instance from mixed
 * attribute input together with optional query variable and request arrays.
 */
final readonly class Get_Tournament_Query {
    /**
     * Initialises the object with routing and filtering context.
     *
     * @param int|string|null $tournament Tournament identifier, slug, or null when not specified.
     * @param string          $template Template name or path.
     * @param string|null     $tab Active tab identifier, or null when not specified.
     * @param string|int      $post_id Post identifier.
     * @param string          $pagename Page name.
     * @param string|null     $match_day Match day value, or null when not specified.
     * @param int|string|null $team_id Team identifier, slug, or null when not specified.
     * @param string|null     $event Event identifier, or null when not specified.
     *
     * @return void
     */
    public function __construct(
        public int|string|null $tournament = null,
        public string $template = '',
        public ?string $tab = null,
        public string|int $post_id = '',
        public string $pagename = '',
        public ?string $match_day = null,
        public int|string|null $team_id = null,
        public ?string $event = null
    ) {}
}
