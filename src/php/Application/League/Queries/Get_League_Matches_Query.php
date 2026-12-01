<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;


/**
 * Query for retrieving league matches for [matches].
 */
final readonly class Get_League_Matches_Query {
    public ?int $league_id;
    public int $team;
    public string $template;
    public string $template_type;
    public ?string $season;
    public string $limit;
    public string $matches;
    public string $home_only;
    public ?string $group;
    public string $time;
    public string $show_match_day_selection;
    public ?int $post_id;

    public function __construct(
        ?int $league_id = null,
        int $team = 0,
        string $template = 'daily',
        string $template_type = 'tabs',
        ?string $season = null,
        string $limit = 'true',
        string $matches = 'current',
        string $home_only = 'false',
        ?string $group = null,
        string $time = '',
        string $show_match_day_selection = '',
        ?int $post_id = null
    ) {
        $this->league_id                = ( null !== $league_id && $league_id > 0 ) ? $league_id : null;
        $this->team                     = $team;
        $this->template                 = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $template );
        $this->template_type            = preg_replace( '/[^A-Za-z0-9_-]/', '', $template_type ) ?: 'tabs';
        $this->season                   = ( null !== $season && '' !== trim( $season ) && false !== $season ) ? trim( (string) $season ) : null;
        $this->limit                    = (string) $limit;
        $this->matches                  = (string) $matches;
        $this->home_only                = (string) $home_only;
        $this->group                    = ( null !== $group && '' !== trim( $group ) && false !== $group ) ? trim( (string) $group ) : null;
        $this->time                     = preg_replace( '/[^A-Za-z0-9_-]/', '', $time ) ?: '';
        $this->show_match_day_selection = (string) $show_match_day_selection;
        $this->post_id                  = $post_id;
    }

}
