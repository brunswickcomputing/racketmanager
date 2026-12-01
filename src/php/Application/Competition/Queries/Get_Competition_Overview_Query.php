<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

use function preg_replace;
use function trim;

/**
 * Query for retrieving competition overview data for the [competition-overview] shortcode.
 */
final readonly class Get_Competition_Overview_Query {
    public ?int $competition_id;
    public ?string $competition_name;
    public ?int $season;
    public string $template;

    public function __construct(
        ?int $competition_id = null,
        ?string $competition_name = null,
        ?int $season = null,
        string $template = ''
    ) {
        $this->competition_id   = ( null !== $competition_id && $competition_id > 0 ) ? $competition_id : null;
        $this->competition_name = ( null !== $competition_name && '' !== trim( $competition_name ) ) ? trim( $competition_name ) : null;
        $this->season           = ( null !== $season && $season > 0 ) ? $season : null;
        $this->template         = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
    }
}
