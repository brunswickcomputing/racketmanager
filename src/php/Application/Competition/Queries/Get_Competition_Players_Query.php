<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

use function preg_replace;
use function trim;

/**
 * Query for retrieving competition players data for the [competition-players] shortcode.
 */
final readonly class Get_Competition_Players_Query {
    public ?int $competition_id;
    public ?string $competition_name;
    public ?int $season;
    public ?string $player_identifier;
    public string $template;

    public function __construct(
        ?int $competition_id = null,
        ?string $competition_name = null,
        ?int $season = null,
        ?string $player_identifier = null,
        string $template = ''
    ) {
        $this->competition_id    = ( null !== $competition_id && $competition_id > 0 ) ? $competition_id : null;
        $this->competition_name  = ( null !== $competition_name && '' !== trim( $competition_name ) ) ? trim( $competition_name ) : null;
        $this->season            = ( null !== $season && $season > 0 ) ? $season : null;
        $this->player_identifier = ( null !== $player_identifier && '' !== trim( $player_identifier ) ) ? trim( $player_identifier ) : null;
        $this->template          = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
    }
}
