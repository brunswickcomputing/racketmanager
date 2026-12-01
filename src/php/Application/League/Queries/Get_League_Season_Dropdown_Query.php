<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;


/**
 * Query for retrieving season dropdown for [season-dropdown].
 */
final readonly class Get_League_Season_Dropdown_Query {
    public ?int $league_id;
    public ?string $season;
    public string $template;

    public function __construct(
        ?int $league_id = null,
        ?string $season = null,
        string $template = ''
    ) {
        $this->league_id = ( null !== $league_id && $league_id > 0 ) ? $league_id : null;
        $this->season    = ( null !== $season && '' !== trim( $season ) && false !== $season ) ? trim( (string) $season ) : null;
        $this->template  = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
    }

}
