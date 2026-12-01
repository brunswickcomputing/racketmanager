<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;


/**
 * Query for retrieving league archive data for [leaguearchive].
 */
final readonly class Get_League_Archive_Query {
    public ?string $league_name;
    public string $standings;
    public string $crosstable;
    public string $matches;
    public string $teams;
    public string $template;
    public string $matches_template_type;
    public ?string $tab;
    public int|string|null $post_id;
    public ?string $match_day;
    public ?string $team_id;
    public ?string $player_id;
    public ?string $team;

    public function __construct(
        ?string $league_name = null,
        string $standings = 'last5',
        string $crosstable = '',
        string $matches = '',
        string $teams = 'list',
        string $template = '',
        string $matches_template_type = '',
        ?string $tab = null,
        int|string|null $post_id = null,
        ?string $match_day = null,
        ?string $team_id = null,
        ?string $player_id = null,
        ?string $team = null
    ) {
        $this->league_name           = ( null !== $league_name && '' !== trim( $league_name ) ) ? trim( $league_name ) : null;
        $this->standings             = preg_replace( '/[^A-Za-z0-9_-]/', '', $standings ) ?: 'last5';
        $this->crosstable            = preg_replace( '/[^A-Za-z0-9_-]/', '', $crosstable ) ?: '';
        $this->matches               = preg_replace( '/[^A-Za-z0-9_-]/', '', $matches ) ?: '';
        $this->teams                 = preg_replace( '/[^A-Za-z0-9_-]/', '', $teams ) ?: 'list';
        $this->template              = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
        $this->matches_template_type = preg_replace( '/[^A-Za-z0-9_-]/', '', $matches_template_type ) ?: '';
        $this->tab                   = ( null !== $tab && '' !== trim( $tab ) ) ? trim( $tab ) : null;
        $this->post_id               = $post_id;
        $this->match_day             = $match_day;
        $this->team_id               = $team_id;
        $this->player_id             = $player_id;
        $this->team                  = $team;
    }

}
