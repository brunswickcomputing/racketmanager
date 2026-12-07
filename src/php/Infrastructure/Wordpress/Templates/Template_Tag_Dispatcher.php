<?php
/**
 * Template Tag Dispatcher
 *
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Templates
 */

declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Templates;

use Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Shortcode_Registrar;
use Racketmanager\Public_Api;
use Racketmanager\Services\Container\Simple_Container;

/**
 * Dispatches template tag calls directly to typed shortcode adapters.
 */
final class Template_Tag_Dispatcher {

    /**
     * Optional explicit container override (for testing or custom lifecycles).
     *
     * @var Simple_Container|null
     */
    private static ?Simple_Container $container = null;

    /**
     * Cache of tag to [class-string, method] definition.
     *
     * @var array<string, array{0: class-string, 1: string}>|null
     */
    private static ?array $tag_map = null;

    /**
     * Override or reset the active container instance.
     *
     * @internal For test isolation only.
     *
     * @param Simple_Container|null $container Container instance or null to reset.
     */
    public static function set_container( ?Simple_Container $container ): void {
        self::$container = $container;
    }

    /**
     * Resolve the active dependency injection container.
     *
     * @return Simple_Container|null
     */
    public static function container(): ?Simple_Container {
        if ( null !== self::$container ) {
            return self::$container;
        }

        $container = Plugin_Bootstrap::container();
        if ( $container instanceof Simple_Container ) {
            return $container;
        }

        return null;
    }

    /**
     * Retrieve the tag-to-adapter mapping table derived from Shortcode_Registrar::SHORTCODE_DEFINITIONS.
     *
     * @return array<string, array{0: class-string, 1: string}>
     */
    public static function get_map(): array {
        if ( null === self::$tag_map ) {
            self::$tag_map = [];
            foreach ( Shortcode_Registrar::SHORTCODE_DEFINITIONS as [ $tag, $class, $method ] ) {
                self::$tag_map[ $tag ] = [ $class, $method ];
            }
        }
        return self::$tag_map;
    }

    /**
     * Normalise attributes the way WordPress shortcode parsing did for the legacy string path.
     *
     * Keys are lower-cased; scalar values (including booleans and null) are cast to strings.
     * Arrays and objects are passed through untouched.
     *
     * @param array<string|int, mixed> $args Raw attributes.
     * @return array<string, mixed>
     */
    public static function normalise_args( array $args ): array {
        $normalised = [];
        foreach ( $args as $key => $value ) {
            if ( null === $value || is_scalar( $value ) ) {
                $value = (string) $value;
            }
            $normalised[ strtolower( (string) $key ) ] = $value;
        }
        return $normalised;
    }

    /**
     * Legacy fallback: render the tag through WordPress shortcode processing.
     *
     * Used when no container is available (e.g. templates or emails rendered outside the plugin
     * lifecycle) or when the tag has no registered adapter. Degrades to an empty string when
     * WordPress shortcode processing is not available.
     *
     * @param string               $tag  Shortcode tag.
     * @param array<string, mixed> $args Attribute arguments.
     * @return string
     */
    private static function render_via_shortcode( string $tag, array $args ): string {
        if ( ! function_exists( 'do_shortcode' ) ) {
            return '';
        }
        $shortcode = '[' . $tag;
        foreach ( $args as $key => $value ) {
            $shortcode .= ' ' . $key . "='" . ( is_scalar( $value ) || null === $value ? (string) $value : 'Array' ) . "'";
        }
        $shortcode .= ']';
        return do_shortcode( $shortcode );
    }

    /**
     * Determines whether the tag has an active filter or customised callback requiring standard shortcode processing.
     *
     * @param string                $tag           Shortcode tag.
     * @param class-string          $service_class Expected service class from SHORTCODE_DEFINITIONS.
     * @param string                $method        Expected method name from SHORTCODE_DEFINITIONS.
     * @param Simple_Container|null $container     Active container instance.
     * @return bool True if do_shortcode must be used to preserve extensibility.
     */
    /**
     * Determines whether the tag has an active filter or customised callback requiring standard shortcode processing.
     *
     * @param string                $tag           Shortcode tag.
     * @param class-string          $service_class Expected service class from SHORTCODE_DEFINITIONS.
     * @param string                $method        Expected method name from SHORTCODE_DEFINITIONS.
     * @param Simple_Container|null $container     Active container instance.
     * @return bool True if do_shortcode must be used to preserve extensibility.
     */
    public static function should_fallback_to_shortcode(
        string $tag,
        string $service_class,
        string $method,
        ?Simple_Container $container = null
    ): bool {
        if ( self::has_shortcode_filters() ) {
            return true;
        }

        $shortcode_tags = $GLOBALS['shortcode_tags'] ?? null;
        if ( ! is_array( $shortcode_tags ) || ! array_key_exists( $tag, $shortcode_tags ) ) {
            return true;
        }

        return ! self::is_default_callback( $shortcode_tags[ $tag ], $service_class, $method, $container );
    }

    /**
     * Checks whether any filters are hooked into WordPress shortcode processing.
     *
     * @return bool
     */
    private static function has_shortcode_filters(): bool {
        return function_exists( 'has_filter' )
               && ( false !== has_filter( 'pre_do_shortcode_tag' ) || false !== has_filter( 'do_shortcode_tag' ) );
    }

    /**
     * Checks if a registered shortcode callback matches the default adapter definition.
     *
     * @param mixed                 $callback      The callback registered in $GLOBALS['shortcode_tags'].
     * @param class-string          $service_class Expected service class.
     * @param string                $method        Expected method name.
     * @param Simple_Container|null $container     Active container instance.
     * @return bool True if callback matches the default definition.
     */
    private static function is_default_callback(
        mixed $callback,
        string $service_class,
        string $method,
        ?Simple_Container $container
    ): bool {
        if ( ! is_array( $callback ) || 2 !== count( $callback ) ) {
            return false;
        }

        $target        = $callback[0] ?? null;
        $target_method = $callback[1] ?? null;

        if ( $target_method !== $method ) {
            return false;
        }

        return is_object( $target )
            && null !== $container
            && $container->has( $service_class )
            && $target === $container->get( $service_class );
    }

    /**
     * Dispatches a template tag call directly to its registered adapter method.
     *
     * Falls back to shortcode processing when:
     * - The tag is unmapped.
     * - The container is unavailable.
     * - Filters are hooked into pre_do_shortcode_tag or do_shortcode_tag.
     * - The registered shortcode callback has been customised or re-registered by third parties.
     *
     * @param string               $tag  Shortcode tag.
     * @param array<string, mixed> $args Attribute arguments.
     * @return string Rendered markup.
     */
    public static function render( string $tag, array $args = [] ): string {
        $args      = self::normalise_args( $args );
        $map       = self::get_map();
        $container = self::container();

        if ( isset( $map[ $tag ] ) && null !== $container ) {
            [ $service_class, $method ] = $map[ $tag ];

            if ( ! self::should_fallback_to_shortcode( $tag, $service_class, $method, $container ) ) {
                $service = $container->get( $service_class );
                return (string) $service->$method( $args );
            }
        }

        return self::render_via_shortcode( $tag, $args );
    }
}
