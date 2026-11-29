<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

use Racketmanager\Domain\Shared\Seo_Slug;
use function htmlspecialchars;
use function is_array;
use function is_numeric;
use function is_string;
use function trim;
use function wp_strip_all_tags;
use function wp_unslash;

/**
 * Represents normalised query data used to resolve a tournament match.
 *
 * Stores the optional tournament name, fixture identifier, and referrer after input
 * has been collected and normalised from attributes, query variables, and request
 * parameters. Tournament values are decoded from SEO slugs, match identifiers are
 * converted to integers when numeric, and blank values are treated as absent.
 */
final readonly class Get_Tournament_Match_Query {
    /**
     * Creates a new instance with optional tournament, fixture, and referrer context.
     *
     * @param string|null $tournament The tournament name or identifier.
     * @param int|null    $fixture_id The fixture identifier.
     * @param string|null $referrer The referrer value.
     *
     * @return void
     */
    public function __construct(
        public ?string $tournament = null,
        public ?int $fixture_id = null,
        public ?string $referrer = null
    ) {}

    /**
     * Creates an instance from shortcode attributes, query variables, request values, and an optional referrer.
     *
     * @param array|string $atts Shortcode attributes containing optional tournament and match identifier values.
     * @param array        $query_vars Query variables used as fallback sources for tournament and match identifier values.
     * @param array        $get Request values used as fallback sources before query variables.
     * @param string|null  $referrer Optional referrer value to normalize.
     *
     * @return self Instance populated with the resolved tournament, fixture identifier, and referrer.
     */
    public static function from_atts( array|string $atts, array $query_vars = [], array $get = [], ?string $referrer = null ): self {
        $atts_array = is_array( $atts ) ? $atts : [];

        $tournament = $atts_array['tournament'] ?? null;
        if ( ! $tournament ) {
            if ( ! empty( $get['tournament'] ) ) {
                $tournament = htmlspecialchars( wp_strip_all_tags( wp_unslash( (string) $get['tournament'] ) ) );
            } elseif ( isset( $query_vars['tournament'] ) ) {
                $tournament = $query_vars['tournament'];
            }
        }

        if ( is_string( $tournament ) && '' !== trim( $tournament ) ) {
            $tournament = Seo_Slug::decode( trim( $tournament ) );
        } else {
            $tournament = null;
        }

        $fixture_id = $atts_array['match_id'] ?? null;
        if ( ! $fixture_id ) {
            if ( ! empty( $get['match_id'] ) ) {
                $fixture_id = $get['match_id'];
            } elseif ( isset( $query_vars['match_id'] ) ) {
                $fixture_id = $query_vars['match_id'];
            }
        }

        $fixture_id = is_numeric( $fixture_id ) ? (int) $fixture_id : null;

        $referrer = ( null !== $referrer && '' !== trim( $referrer ) ) ? trim( $referrer ) : null;

        return new self( $tournament, $fixture_id, $referrer );
    }
}
