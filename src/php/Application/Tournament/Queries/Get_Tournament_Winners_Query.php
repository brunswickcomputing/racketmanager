<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

use function is_array;
use function is_numeric;
use function is_string;
use function trim;

/**
 * Represents the parameters used to query tournament winners.
 *
 * Encapsulates an optional tournament identifier and template name for winner
 * retrieval or rendering. Instances may be created directly or normalised from
 * shortcode attributes, query variables, and request parameters.
 */
final readonly class Get_Tournament_Winners_Query {
    /**
     * Initialises the instance with the tournament identifier and template.
     *
     * @param int|string|null $tournament_id Tournament identifier, or null when not specified.
     * @param string          $template Template name or content.
     *
     * @return void
     */
    public function __construct(
        public int|string|null $tournament_id = null,
        public string $template = ''
    ) {}

    /**
     * Creates an instance from shortcode attributes, query variables, and request values.
     *
     * @param array|string $atts Shortcode attributes as an array, or a non-array value to ignore.
     * @param array        $query_vars Query variables used as fallback sources for the identifier.
     * @param array        $get Request values used as fallback sources for the identifier.
     *
     * @return self Instance populated with the resolved identifier and template.
     */
    public static function from_atts( array|string $atts, array $query_vars = [], array $get = [] ): self {
        $atts_array = is_array( $atts ) ? $atts : [];

        $id = $atts_array['id'] ?? null;
        if ( ! $id ) {
            if ( ! empty( $get['tournament_id'] ) ) {
                $id = $get['tournament_id'];
            } elseif ( isset( $query_vars['tournament_id'] ) ) {
                $id = $query_vars['tournament_id'];
            } elseif ( ! empty( $get['id'] ) ) {
                $id = $get['id'];
            } elseif ( isset( $query_vars['id'] ) ) {
                $id = $query_vars['id'];
            }
        }

        if ( is_numeric( $id ) ) {
            $id = (int) $id;
        } elseif ( is_string( $id ) && '' !== trim( $id ) ) {
            $id = trim( $id );
        } else {
            $id = null;
        }

        return new self(
            $id,
            isset( $atts_array['template'] ) ? (string) $atts_array['template'] : ''
        );
    }
}
