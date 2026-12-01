<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Club\Queries;

/**
 * Query for retrieving club details for the [club] shortcode.
 */
final readonly class Get_Club_Query {
    public ?string $club_name;
    public string $template;

    public function __construct(
        ?string $club_name = null,
        string $template = ''
    ) {
        $this->club_name = ( null !== $club_name && '' !== trim( $club_name ) ) ? trim( $club_name ) : null;
        $this->template  = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
    }
}
