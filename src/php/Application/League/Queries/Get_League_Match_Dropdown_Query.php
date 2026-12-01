<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;


/**
 * Query for retrieving match dropdown for [match-dropdown].
 */
final readonly class Get_League_Match_Dropdown_Query {
    public ?int $league_id;
    public ?string $season;
    public ?int $match_id;
    public string $template;

    public function __construct(
        ?int $league_id = null,
        ?string $season = null,
        ?int $match_id = null,
        string $template = ''
    ) {
        $this->league_id = ( null !== $league_id && $league_id > 0 ) ? $league_id : null;
        $this->season    = ( null !== $season && '' !== trim( $season ) && false !== $season ) ? trim( (string) $season ) : null;
        $this->match_id  = ( null !== $match_id && $match_id > 0 ) ? $match_id : null;
        $this->template  = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
    }

}
