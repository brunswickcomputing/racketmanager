<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

use function preg_replace;
use function trim;

/**
 * Query for retrieving competition clubs data for the [competition-clubs] shortcode.
 */
final readonly class Get_Competition_Clubs_Query {
    public ?int $competition_id;
    public ?string $competition_name;
    public ?int $season;
    public ?string $club_identifier;
    public string $template;

    public function __construct(
        ?int $competition_id = null,
        ?string $competition_name = null,
        ?int $season = null,
        ?string $club_identifier = null,
        string $template = ''
    ) {
        $this->competition_id   = ( null !== $competition_id && $competition_id > 0 ) ? $competition_id : null;
        $this->competition_name = ( null !== $competition_name && '' !== trim( $competition_name ) ) ? trim( $competition_name ) : null;
        $this->season           = ( null !== $season && $season > 0 ) ? $season : null;
        $this->club_identifier  = ( null !== $club_identifier && '' !== trim( $club_identifier ) ) ? trim( $club_identifier ) : null;
        $this->template         = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
    }
}
