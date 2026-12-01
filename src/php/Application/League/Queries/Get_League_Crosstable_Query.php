<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;


/**
 * Query for retrieving crosstable data for [crosstable].
 */
final readonly class Get_League_Crosstable_Query {
    public ?int $league_id;
    public ?string $group;
    public string $template;
    public string $mode;
    public ?string $season;

    public function __construct(
        ?int $league_id = null,
        ?string $group = null,
        string $template = '',
        string $mode = '',
        ?string $season = null
    ) {
        $this->league_id = ( null !== $league_id && $league_id > 0 ) ? $league_id : null;
        $this->group     = ( null !== $group && '' !== trim( $group ) && false !== $group ) ? trim( (string) $group ) : null;
        $this->template  = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
        $this->mode      = preg_replace( '/[^A-Za-z0-9_-]/', '', $mode ) ?: '';
        $this->season    = ( null !== $season && '' !== trim( $season ) && false !== $season ) ? trim( (string) $season ) : null;
    }

}
