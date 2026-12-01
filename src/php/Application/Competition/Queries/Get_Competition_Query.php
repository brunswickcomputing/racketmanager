<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

use function is_int;
use function is_string;
use function preg_replace;
use function trim;

/**
 * Query for retrieving competition details for the [competition] shortcode.
 */
final readonly class Get_Competition_Query {
    public ?int $competition_id;
    public ?string $competition_name;
    public ?string $season;
    public string $template;
    public ?string $tab;
    public bool $is_singular;
    public string|int $post_id;
    public string $pagename;

    public function __construct(
        ?int $competition_id = null,
        ?string $competition_name = null,
        ?string $season = null,
        string $template = '',
        ?string $tab = null,
        bool $is_singular = false,
        string|int $post_id = '',
        string $pagename = ''
    ) {
        $this->competition_id   = ( null !== $competition_id && $competition_id > 0 ) ? $competition_id : null;
        $this->competition_name = ( null !== $competition_name && '' !== trim( $competition_name ) ) ? trim( $competition_name ) : null;
        $this->season           = ( null !== $season && '' !== trim( $season ) && false !== $season ) ? trim( (string) $season ) : null;
        $this->template         = preg_replace( '/[^A-Za-z0-9_-]/', '', $template ) ?: '';
        $this->tab              = ( null !== $tab && '' !== trim( $tab ) ) ? trim( $tab ) : null;
        $this->is_singular      = $is_singular;
        $this->post_id          = ( is_int( $post_id ) || is_string( $post_id ) ) ? $post_id : '';
        $this->pagename         = ( is_int( $pagename ) || is_string( $pagename ) ) ? (string) $pagename : '';
    }
}
