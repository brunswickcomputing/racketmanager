<?php
/**
 * Public API: Public_Api class
 *
 * @author Paul Moffat
 * @package RacketManager
 */

declare( strict_types=1 );

namespace Racketmanager;

use Racketmanager\Application\Player\Ports\Player_Roster_Policy_Interface;
use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;
use Racketmanager\Domain\Communication\Message;
use Racketmanager\Domain\Player\User;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap;
use Racketmanager\Domain\Communication\Ports\Message_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;
use Racketmanager\Services\Container\Simple_Container;

/**
 * Public facade providing a stable, supported integration API for external themes and plugins.
 */
final class Public_Api {

    /**
     * Shared DI container instance.
     *
     * @var Simple_Container|null
     */
    private static ?Simple_Container $container = null;

    /**
     * Initialise the public API with the dependency injection container.
     *
     * @param Simple_Container $container Dependency injection container.
     * @return void
     */
    public static function init( Simple_Container $container ): void {
        self::$container = $container;
    }

    /**
     * Reset the cached container instance (primarily for testing).
     *
     * @return void
     */
    public static function reset(): void {
        self::$container = null;
    }

    /**
     * Resolve the active dependency injection container.
     *
     * @return Simple_Container|null
     */
    public static function get_container(): ?Simple_Container {
        if ( class_exists( Template_Tag_Dispatcher::class ) && null !== Template_Tag_Dispatcher::container() ) {
            return Template_Tag_Dispatcher::container();
        }
        if ( null !== self::$container ) {
            return self::$container;
        }
        $container = Plugin_Bootstrap::container();
        if ( $container instanceof Simple_Container ) {
            self::$container = $container;
        }
        return self::$container;
    }

    /**
     * Alias for get_container().
     *
     * @return Simple_Container|null
     */
    public static function container(): ?Simple_Container {
        return self::get_container();
    }

    /**
     * Find a user by their WordPress / RacketManager user ID.
     *
     * @param int $user_id User ID.
     * @return User|null User domain entity or null if not found or container unavailable.
     */
    public static function get_user( int $user_id ): ?User {
        if ( $user_id <= 0 ) {
            return null;
        }
        $container = self::get_container();
        if ( ! $container?->has_definition( User_Repository_Interface::class ) ) {
            return null;
        }
        /**
         * User repository instance.
         *
         * @var User_Repository_Interface $repo
         */
        $repo = $container->get( User_Repository_Interface::class );
        return $repo->find( $user_id );
    }

    /**
     * Encode a string into an SEO-friendly URL slug.
     *
     * @param string $string_field Input string to encode.
     * @return string Encoded slug.
     */
    public static function seo_url( string $string_field ): string {
        return Seo_Slug::encode( $string_field );
    }

    /**
     * Decode an SEO-friendly URL slug back to its approximate text representation.
     *
     * @param string $string_field Input slug to decode.
     * @return string Decoded string.
     */
    public static function un_seo_url( string $string_field ): string {
        return Seo_Slug::decode( $string_field );
    }

    /**
     * Get the count of unread messages for a user.
     *
     * @param int $user_id User ID.
     * @return int Unread message count, or 0 if repository unavailable.
     */
    public static function get_unread_message_count( int $user_id ): int {
        if ( $user_id <= 0 ) {
            return 0;
        }
        $container = self::get_container();
        if ( ! $container?->has_definition( Message_Repository_Interface::class ) ) {
            return 0;
        }
        /**
         * Message repository instance.
         *
         * @var Message_Repository_Interface $repo
         */
        $repo  = $container->get( Message_Repository_Interface::class );
        $count = $repo->find_by_user(
            $user_id,
            [
                'count'  => true,
                'status' => 'unread',
            ]
        );
        return is_int( $count ) ? $count : 0;
    }

    /**
     * Retrieve messages for a user or message count with custom arguments.
     *
     * @param int                  $user_id User ID.
     * @param array<string, mixed> $args    Query arguments (e.g. ['count' => true, 'status' => 'unread']).
     * @return array<int, Message>|int List of messages or message count.
     */
    public static function get_messages( int $user_id, array $args = [] ): array|int {
        if ( $user_id <= 0 ) {
            return empty( $args['count'] ) ? [] : 0;
        }
        $container = self::get_container();
        if ( ! $container?->has_definition( Message_Repository_Interface::class ) ) {
            return empty( $args['count'] ) ? [] : 0;
        }
        /**
         * Message repository instance.
         *
         * @var Message_Repository_Interface $repo
         */
        $repo = $container->get( Message_Repository_Interface::class );
        return $repo->find_by_user( $user_id, $args );
    }

    /**
     * Resolve management URL for administrative and portal sections.
     *
     * @param string               $section    Section identifier (e.g. 'clubs', 'competitions').
     * @param string               $view       Optional subview (e.g. 'club', 'players').
     * @param array<string, mixed> $query_args Optional query parameters.
     * @return string
     */
    public static function manage_url( string $section, string $view = '', array $query_args = [] ): string {
        $container = self::get_container();
        if ( null !== $container && $container->is_registered( Manage_Url_Resolver_Interface::class ) ) {
            $resolver = $container->get( Manage_Url_Resolver_Interface::class );
            if ( $resolver instanceof Manage_Url_Resolver_Interface ) {
                return $resolver->get_url( $section, $view, $query_args );
            }
        }

        $route_mapper = new Manage_Route_Mapper();
        $admin_page   = $route_mapper->section_to_admin_page( $section );
        $query        = [ 'page' => $admin_page ];
        if ( '' !== $view ) {
            $query['view'] = $view;
        }
        $query = array_merge( $query, $query_args );

        if ( function_exists( 'admin_url' ) ) {
            return admin_url( 'admin.php?' . http_build_query( $query ) );
        }

        return '/wp-admin/admin.php?' . http_build_query( $query );
    }

    /**
     * Check whether the current request is executing within the frontend management portal context.
     *
     * @return bool
     */
    public static function is_manage_portal_context(): bool {
        $container = self::get_container();
        if ( null !== $container && $container->is_registered( Manage_Url_Resolver_Interface::class ) ) {
            $resolver = $container->get( Manage_Url_Resolver_Interface::class );
            if ( $resolver instanceof Manage_Url_Resolver_Interface ) {
                return $resolver->is_portal_context();
            }
        }

        return false;
    }

    /**
     * Determine whether an LTA tennis number (BTM) is required.
     *
     * @return bool
     */
    public static function is_lta_number_required(): bool {
        $container = self::get_container();
        if ( null !== $container ) {
            if ( $container->is_registered( Player_Roster_Policy_Interface::class ) ) {
                $policy = $container->get( Player_Roster_Policy_Interface::class );
                if ( $policy instanceof Player_Roster_Policy_Interface ) {
                    return $policy->is_lta_number_required();
                }
            }
            if ( $container->is_registered( Option_Service::class ) ) {
                $service = $container->get( Option_Service::class );
                if ( $service instanceof Option_Service ) {
                    return $service->is_lta_number_required();
                }
            }
        }

        return false;
    }

    /**
     * Render an alert message box.
     *
     * @param string      $message  Message text to display.
     * @param string      $type     Alert type (e.g. 'success', 'danger', 'warning', 'info').
     * @param string|null $template Optional custom template layout.
     * @return string Rendered alert HTML.
     */
    public static function show_alert( string $message, string $type = 'info', ?string $template = null ): string {
        $rendered = Template_Tag_Dispatcher::render(
            'show-alert',
            [
                'msg'      => $message,
                'type'     => $type,
                'template' => $template,
            ]
        );

        if ( '' !== $rendered && '[' !== $rendered[0] ) {
            return $rendered;
        }

        if ( 'modal' === $template ) {
            return sprintf( '<div class="alert alert-%s alert-modal" role="alert">%s</div>', esc_attr( $type ), esc_html( $message ) );
        }

        return sprintf( '<div class="alert alert-%s" role="alert">%s</div>', esc_attr( $type ), esc_html( $message ) );
    }
}
