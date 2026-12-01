<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;

/**
 * Query for retrieving league standings for the [standings] shortcode.
 */
final readonly class Get_League_Standings_Query {
    public ?int $league_id;
    public ?string $season;
    public ?string $group;
    public string $template;
    public bool $widget;

    public function __construct(
        ?int $league_id = null,
        ?string $season = null,
        ?string $group = null,
        string $template = '',
        bool $widget = false
    ) {
        $this->league_id = ( null !== $league_id && $league_id > 0 ) ? $league_id : null;
        $this->season    = ( null !== $season && '' !== trim( $season ) && false !== $season ) ? trim( (string) $season ) : null;
        $this->group     = ( null !== $group && '' !== trim( $group ) && false !== $group ) ? trim( (string) $group ) : null;
        $this->template  = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
        $this->widget    = $widget;
    }

}
