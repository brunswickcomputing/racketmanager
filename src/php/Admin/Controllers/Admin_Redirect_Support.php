<?php
declare( strict_types=1 );
/**
 * Admin redirect support
 *
 * Shared resolver state and helpers used by the admin redirect URL builders.
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Url_Resolver;

/**
 * Shared helpers for redirect URL builders.
 *
 * @package RacketManager
 * @subpackage Admin\Controllers
 */
final class Admin_Redirect_Support {

    private static ?Manage_Url_Resolver_Interface $resolver = null;

    /**
     * Set the URL resolver instance.
     *
     * @param Manage_Url_Resolver_Interface|null $resolver URL resolver instance.
     *
     * @return void
     */
    public static function set_resolver( ?Manage_Url_Resolver_Interface $resolver ): void {
        self::$resolver = $resolver;
    }

    /**
     * Get the manage URL resolver instance.
     *
     * @return Manage_Url_Resolver_Interface
     */
    public static function get_resolver(): Manage_Url_Resolver_Interface {
        if ( null === self::$resolver ) {
            self::$resolver = new Manage_Url_Resolver( new Manage_Route_Mapper() );
        }

        return self::$resolver;
    }

    /**
     * Resolve the target redirect URL using the URL resolver in portal context, or admin_url() in admin context.
     *
     * @param string               $section            Section slug.
     * @param array<string, mixed> $args               Arguments including view and query parameters.
     * @param string               $default_admin_page Default admin page slug.
     *
     * @return string
     */
    public static function resolve_screen_url( string $section, array $args, string $default_admin_page ): string {
        $resolver = self::get_resolver();
        if ( $resolver->is_portal_context() ) {
            $view       = strval( $args['view'] ?? '' );
            $query_args = $args;
            unset( $query_args['page'], $query_args['view'] );
            return $resolver->get_url( $section, $view, $query_args );
        }

        if ( ! isset( $args['page'] ) || '' === $args['page'] ) {
            $args['page'] = $default_admin_page;
        }

        return add_query_arg( $args, admin_url( 'admin.php' ) );
    }

    /**
     * Preserve optional context parameters from request data.
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post  Posted form data.
     *
     * @return array<string, string>
     */
    public static function preserve_optional_context_params( array $query, array $post ): array {
        $keys     = array( 'leg', 'match_day', 'mode', 'season' );
        $optional = array();

        foreach ( $keys as $key ) {
            if ( isset( $query[ $key ] ) && '' !== strval( $query[ $key ] ) ) {
                $optional[ $key ] = sanitize_text_field( wp_unslash( strval( $query[ $key ] ) ) );
                continue;
            }

            if ( isset( $post[ $key ] ) && '' !== strval( $post[ $key ] ) ) {
                $optional[ $key ] = sanitize_text_field( wp_unslash( strval( $post[ $key ] ) ) );
            }
        }

        return $optional;
    }
}
