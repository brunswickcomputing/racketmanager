<?php
declare( strict_types=1 );
/**
 * Tournament redirect URL builder
 *
 * Centralizes PRG redirect URL construction for tournament admin controllers.
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

/**
 * Builds redirect URLs for tournament admin screens.
 *
 * @package RacketManager
 * @subpackage Admin\Controllers
 */
final class Tournament_Redirect_Url_Builder {

    /**
     * Build redirect URL for tournament draw-like views.
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post  Posted form data.
     * @param string               $view  'draw'|'setup-event'.
     * @param int|null             $tournament_id Tournament ID.
     * @param int|null             $league_id     League ID.
     * @param string               $tab           Tab.
     *
     * @return string
     */
    public static function tournament_draw_view(
        array $query,
        array $post,
        string $view,
        ?int $tournament_id,
        ?int $league_id,
        string $tab
    ): string {
        $args = array(
            'page'       => isset( $query['page'] ) ? sanitize_text_field( wp_unslash( strval( $query['page'] ) ) ) : 'racketmanager-tournaments',
            // For PRG, force the target view explicitly (do not carry over a stale query value).
            'view'       => $view,
            'tournament' => $tournament_id,
            'league'     => $league_id,
            'tab'        => $tab,
        );

        $args = array_merge( $args, Admin_Redirect_Support::preserve_optional_context_params( $query, $post ) );

        return Admin_Redirect_Support::resolve_screen_url( 'tournaments', $args, 'racketmanager-tournaments' );
    }

    /**
     * Build redirect URL for the tournament setup view (admin.php?page=racketmanager-tournaments&view=setup).
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post  Posted form data.
     * @param int|null             $tournament_id Tournament ID.
     *
     * @return string
     */
    public static function tournament_setup_view(
        array $query,
        array $post,
        ?int $tournament_id
    ): string {
        $args = array(
            'page'       => isset( $query['page'] ) ? sanitize_text_field( wp_unslash( strval( $query['page'] ) ) ) : 'racketmanager-tournaments',
            // For PRG, force the target view explicitly (do not carry over a stale query value).
            'view'       => 'setup',
            'tournament' => $tournament_id,
        );

        $args = array_merge( $args, Admin_Redirect_Support::preserve_optional_context_params( $query, $post ) );
        return Admin_Redirect_Support::resolve_screen_url( 'tournaments', $args, 'racketmanager-tournaments' );
    }

    /**
     * Build redirect URL for tournament fixture match view.
     *
     * @param array<string, mixed> $query query string.
     * @param array<string, mixed> $post query string.
     * @param int|null             $tournament_id tournament id.
     * @param int|null             $league_id league id.
     * @param string|null          $final_key final key.
     * @param int|null             $match_id match id.
     *
     * @return string
     */
    public static function tournament_fixture( array $query, array $post, ?int $tournament_id, ?int $league_id, ?string $final_key, ?int $match_id ): string {
        $args = array(
            'page'       => isset( $query['page'] ) ? sanitize_text_field( wp_unslash( strval( $query['page'] ) ) ) : 'racketmanager-tournaments',
            'view'       => 'match',
            'tournament' => $tournament_id,
            'league'     => $league_id,
            'final'      => $final_key,
            'edit'       => $match_id,
        );

        $args = array_merge( $args, Admin_Redirect_Support::preserve_optional_context_params( $query, $post ) );

        return Admin_Redirect_Support::resolve_screen_url( 'tournaments', $args, 'racketmanager-tournaments' );
    }

    /**
     * Build redirect URL for a tournament fixtures list view.
     *
     * @param array<string, mixed> $query query string.
     * @param array<string, mixed> $post query string.
     * @param int|null             $tournament_id tournament id.
     * @param int|null             $league_id league id.
     * @param string|null          $final_key final key.
     *
     * @return string
     */
    public static function tournament_fixtures( array $query, array $post, ?int $tournament_id, ?int $league_id, ?string $final_key ): string {
        $args = array(
            'page'       => isset( $query['page'] ) ? sanitize_text_field( wp_unslash( strval( $query['page'] ) ) ) : 'racketmanager-tournaments',
            'view'       => 'fixtures',
            'tournament' => $tournament_id,
            'league_id'  => $league_id,
            'final'      => $final_key,
        );

        $args = array_merge( $args, Admin_Redirect_Support::preserve_optional_context_params( $query, $post ) );

        return Admin_Redirect_Support::resolve_screen_url( 'tournaments', $args, 'racketmanager-tournaments' );
    }

    /**
     * Build redirect URL for the tournament information view (admin.php?page=racketmanager-tournaments&view=information).
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post  Posted form data.
     * @param int|null             $tournament_id tournament id.
     *
     * @return string
     */
    public static function tournament_information_view(
        array $query,
        array $post,
        ?int $tournament_id
    ): string {
        $args = array(
            'page'       => isset( $query['page'] ) ? sanitize_text_field( wp_unslash( strval( $query['page'] ) ) ) : 'racketmanager-tournaments',
            // For PRG, force the target view explicitly (do not carry over a stale query value).
            'view'       => 'information',
            'tournament' => $tournament_id,
        );

        $args = array_merge( $args, Admin_Redirect_Support::preserve_optional_context_params( $query, $post ) );
        return Admin_Redirect_Support::resolve_screen_url( 'tournaments', $args, 'racketmanager-tournaments' );
    }

    /**
     * Build redirect URL for the tournament plan view (admin.php?page=racketmanager-tournaments&view=plan).
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post  Posted form data.
     * @param int|null             $tournament_id tournament id.
     * @param array<string, mixed> $flags flags.
     *
     * @return string
     */
    public static function tournament_plan_view(
        array $query,
        array $post,
        ?int $tournament_id,
        array $flags = array()
    ): string {
        $args = array_merge(
            array(
                'page'       => isset( $query['page'] ) ? sanitize_text_field( wp_unslash( strval( $query['page'] ) ) ) : 'racketmanager-tournaments',
                'view'       => 'plan',
                'tournament' => $tournament_id,
            ),
            $flags
        );

        $args = array_merge( $args, Admin_Redirect_Support::preserve_optional_context_params( $query, $post ) );

        return Admin_Redirect_Support::resolve_screen_url( 'tournaments', $args, 'racketmanager-tournaments' );
    }

    /**
     * Build redirect URL for tournament modify view.
     *
     * @param array<string, mixed> $query query string.
     * @param int|null             $tournament_id tournament id.
     * @param array<string, mixed> $flags flags.
     *
     * @return string
     */
    public static function tournament_modify( array $query, ?int $tournament_id, array $flags = array() ): string {
        $args = array_merge(
            array(
                'page'       => isset( $query['page'] ) ? sanitize_text_field( wp_unslash( strval( $query['page'] ) ) ) : 'racketmanager-tournaments',
                'view'       => 'modify',
                'tournament' => $tournament_id,
            ),
            $flags
        );

        return Admin_Redirect_Support::resolve_screen_url( 'tournaments', $args, 'racketmanager-tournaments' );
    }

    /**
     * Build redirect URL that returns to the tournament competitions screen after a mutation.
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $extra_args Additional parameters to append or override.
     *
     * @return string
     */
    public static function tournament_competitions_screen( array $query = array(), array $extra_args = array() ): string {
        $args = array(
            'page' => isset( $query['page'] ) && '' !== strval( $query['page'] ) ? sanitize_text_field( wp_unslash( strval( $query['page'] ) ) ) : 'racketmanager-tournaments',
            'view' => 'competitions',
        );

        foreach ( array( 'age_group' ) as $key ) {
            if ( isset( $query[ $key ] ) && '' !== strval( $query[ $key ] ) ) {
                $args[ $key ] = sanitize_text_field( wp_unslash( strval( $query[ $key ] ) ) );
            }
        }

        $args = array_merge( $args, $extra_args );

        return Admin_Redirect_Support::resolve_screen_url( 'tournaments', $args, 'racketmanager-tournaments' );
    }
}
