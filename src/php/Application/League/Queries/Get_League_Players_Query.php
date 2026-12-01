<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;

use Racketmanager\Domain\Shared\Seo_Slug;

/**
 * Query for retrieving league players for [league-players].
 */
final readonly class Get_League_Players_Query {
    public ?int $league_id;
    public ?string $player_id;
    public string $template;
    public ?string $season;

    public function __construct(
        ?int $league_id = null,
        ?string $player_id = null,
        string $template = '',
        ?string $season = null
    ) {
        $this->league_id = ( null !== $league_id && $league_id > 0 ) ? $league_id : null;
        $this->player_id = ( null !== $player_id && '' !== trim( $player_id ) && false !== $player_id ) ? trim( (string) $player_id ) : null;
        $this->template  = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
        $this->season    = ( null !== $season && '' !== trim( $season ) && false !== $season ) ? trim( (string) $season ) : null;
    }

}
