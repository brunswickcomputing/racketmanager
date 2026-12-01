<?php
declare( strict_types=1 );

/**
 * Request context helper for tab and player extraction.
 *
 * @package RacketManager
 * @subpackage Infrastructure
 */

namespace Racketmanager\Infrastructure\Wordpress\Request;

use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Domain\Shared\Seo_Slug;

/**
 * Reads tab and player identifiers from query parameters or WordPress query variables.
 */
final class Request_Context {
    private static ?Query_Vars_Interface $query_vars = null;

    /**
     * Configure fallback query variables reader.
     *
     * @param Query_Vars_Interface|null $query_vars Query variables instance.
     *
     * @return void
     */
    public static function set_query_vars( ?Query_Vars_Interface $query_vars ): void {
        self::$query_vars = $query_vars;
    }

    /**
     * Get player id from explicit argument, GET parameter, or query vars.
     *
     * @param int|null|string           $player_id  Explicit player identifier or null.
     * @param Query_Vars_Interface|null $query_vars Query variables instance.
     *
     * @return string|null
     */
    public static function player_id( int|null|string $player_id = null, ?Query_Vars_Interface $query_vars = null ): ?string {
        if ( $player_id ) {
            return (string) $player_id;
        }
        $qv = $query_vars ?? self::$query_vars;
        if ( ! empty( $_GET['player'] ) ) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $player_id = Seo_Slug::decode( htmlspecialchars( wp_strip_all_tags( wp_unslash( $_GET['player'] ) ) ) ); //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        } elseif ( $qv?->has( 'player' ) ) {
            $player_val = $qv->get( 'player' );
            $player_id  = is_string( $player_val ) ? Seo_Slug::decode( $player_val ) : null;
        } else {
            $player_id = null;
        }
        return $player_id;
    }

    /**
     * Get tab from GET parameter or query vars.
     *
     * @param Query_Vars_Interface|null $query_vars Query variables instance.
     *
     * @return string|null
     */
    public static function tab( ?Query_Vars_Interface $query_vars = null ): ?string {
        $qv = $query_vars ?? self::$query_vars;
        if ( ! empty( $_GET['tab'] ) ) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $tab = wp_strip_all_tags( wp_unslash( $_GET['tab'] ) ); //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        } elseif ( $qv?->has( 'tab' ) ) {
            $tab_val = $qv->get( 'tab' );
            $tab     = is_string( $tab_val ) ? $tab_val : null;
        } else {
            $tab = null;
        }
        return $tab;
    }

    /**
     * Get POST parameters array from superglobal.
     *
     * @return array
     */
    public static function post(): array {
        return $_POST ?? []; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    }

    /**
     * Get REQUEST parameters array from superglobal.
     *
     * @return array
     */
    public static function request(): array {
        return $_REQUEST ?? []; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }
}
