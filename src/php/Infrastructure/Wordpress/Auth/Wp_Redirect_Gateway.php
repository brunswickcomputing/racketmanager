<?php
declare( strict_types=1 );
/**
 * WordPress redirect gateway.
 *
 * @package    RacketManager
 * @subpackage Infrastructure/Wordpress/Auth
 */

namespace Racketmanager\Infrastructure\Wordpress\Auth;

use Racketmanager\Application\Ports\Redirect_Gateway_Interface;

/**
 * URLs and redirect validation via WordPress.
 */
final class Wp_Redirect_Gateway implements Redirect_Gateway_Interface {
    /**
     * Home URL.
     *
     * @param string $path Path.
     *
     * @return string
     */
    public function home_url( string $path = '' ): string {
        return home_url( $path );
    }

    /**
     * Admin URL.
     *
     * @param string $path Path.
     *
     * @return string
     */
    public function admin_url( string $path = '' ): string {
        return admin_url( $path );
    }

    /**
     * Validate redirect.
     *
     * @param string $url      URL.
     * @param string $fallback Fallback.
     *
     * @return string
     */
    public function validate_redirect( string $url, string $fallback ): string {
        return (string) wp_validate_redirect( $url, $fallback );
    }

    /**
     * Login URL.
     *
     * @return string
     */
    public function login_url(): string {
        return wp_login_url();
    }

    /**
     * Sanitize URL.
     *
     * @param string $url URL.
     *
     * @return string
     */
    public function sanitize_url( string $url ): string {
        return esc_url_raw( $url );
    }

    /**
     * Escape URL for output.
     *
     * @param string $url URL.
     *
     * @return string
     */
    public function escape_url( string $url ): string {
        return esc_url( $url );
    }
}
