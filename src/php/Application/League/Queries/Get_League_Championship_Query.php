<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;


/**
 * Query for retrieving league championship data.
 */
final readonly class Get_League_Championship_Query {
    public ?int $league_id;
    public string $template;
    public ?string $season;

    public function __construct(
        ?int $league_id = null,
        string $template = '',
        ?string $season = null
    ) {
        $this->league_id = ( null !== $league_id && $league_id > 0 ) ? $league_id : null;
        $this->template  = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
        $this->season    = ( null !== $season && '' !== trim( $season ) && false !== $season ) ? trim( (string) $season ) : null;
    }

}
