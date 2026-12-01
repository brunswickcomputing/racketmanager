<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;

use Racketmanager\Domain\Shared\Seo_Slug;

/**
 * Query for retrieving league teams for [teams].
 */
final readonly class Get_League_Teams_Query {
    public ?int $league_id;
    public string $template;
    public ?string $team_id;
    public ?string $group;

    public function __construct(
        ?int $league_id = null,
        string $template = '',
        ?string $team_id = null,
        ?string $group = null
    ) {
        $this->league_id = ( null !== $league_id && $league_id > 0 ) ? $league_id : null;
        $this->template  = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
        $this->team_id   = ( null !== $team_id && '' !== trim( $team_id ) && false !== $team_id ) ? trim( (string) $team_id ) : null;
        $this->group     = ( null !== $group && '' !== trim( $group ) && false !== $group ) ? trim( (string) $group ) : null;
    }

}
