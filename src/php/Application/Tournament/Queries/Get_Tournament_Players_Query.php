<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Infrastructure\Wordpress\Request\Request_Context;

use function htmlspecialchars;
use function is_array;
use function is_numeric;
use function is_string;
use function trim;
use function wp_strip_all_tags;
use function wp_unslash;

/**
 * Represents a normalised query for retrieving tournament players.
 *
 * Encapsulates optional tournament and player identifiers resolved from
 * shortcode attributes, query variables, or request data. Identifiers may be
 * numeric IDs or non-empty string values, with empty or invalid input
 * normalised to null.
 *
 * The factory method resolves tournament identifiers from the available
 * request sources and resolves player identifiers through the request context
 * after decoding and sanitising player slug input where applicable.
 */
final readonly class Get_Tournament_Players_Query {
    /**
     * Initialises the object with optional tournament and player identifiers.
     *
     * @param int|string|null $tournament_id Tournament identifier.
     * @param int|string|null $player_id Player identifier.
     *
     * @return void
     */
    public function __construct(
        public int|string|null $tournament_id = null,
        public int|string|null $player_id = null
    ) {}

    /**
     * Creates an instance from attributes, query variables, and request values.
     *
     * @param array|string $atts Attributes containing optional tournament and player values.
     * @param array        $query_vars Query variables used as fallback sources for tournament and player values.
     * @param array        $get Request values used as fallback sources for tournament and player values.
     *
     * @return self Instance initialized with the resolved tournament and player identifiers.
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

        $players = $atts_array['players'] ?? null;
        if ( ! $players ) {
            if ( ! empty( $get['player'] ) ) {
                $players = Seo_Slug::decode( htmlspecialchars( wp_strip_all_tags( wp_unslash( (string) $get['player'] ) ) ) );
            } elseif ( isset( $query_vars['player'] ) ) {
                $players = Seo_Slug::decode( (string) $query_vars['player'] );
            }
        }

        if ( is_numeric( $players ) ) {
            $players = (int) $players;
        } elseif ( is_string( $players ) && '' !== trim( $players ) ) {
            $players = trim( $players );
        } else {
            $players = null;
        }

        $player_id = Request_Context::player_id( $players );
        if ( is_numeric( $player_id ) ) {
            $player_id = (int) $player_id;
        }

        return new self( $id, $player_id );
    }
}
