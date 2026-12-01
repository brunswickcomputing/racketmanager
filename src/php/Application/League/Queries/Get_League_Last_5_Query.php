<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;


/**
 * Query for retrieving last 5 matches for [last-5].
 */
final readonly class Get_League_Last_5_Query {
    public ?int $league_id;
    public ?int $team_id;
    public string $template;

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
