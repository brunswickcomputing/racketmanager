<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;

/**
 * Query object for requesting the last five league results.
 *
 * Stores optional league and team identifiers along with a sanitised template
 * name used to control result rendering or selection. Non-positive identifiers
 * are normalised to null, and the template value is restricted to letters,
 * numbers, underscores, and hyphens.
 */
final readonly class Get_League_Last_Five_Query {
    public ?int $league_id;
    public ?int $team_id;
    public string $template;

    /**
     * Initialises the instance with optional league, team, and template values.
     *
     * @param int|null $league_id Optional league ID. Must be greater than zero to be retained.
     * @param int|null $team_id Optional team ID. Must be greater than zero to be retained.
     * @param string   $template Optional template identifier, sanitised to alphanumeric characters, underscores, and hyphens.
     *
     * @return void
     */
    public function __construct(
        ?int $league_id = null,
        ?int $team_id = null,
        string $template = ''
    ) {
        $this->league_id = ( null !== $league_id && $league_id > 0 ) ? $league_id : null;
        $this->team_id   = ( null !== $team_id && $team_id > 0 ) ? $team_id : null;
        $this->template  = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
    }
}
