<?php
declare( strict_types=1 );
/**
 * Redirect / URL gateway port.
 *
 * @package    RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Ports;

/**
 * Site URLs and redirect validation.
 */
interface Redirect_Gateway_Interface {
    /**
     * Home URL.
     *
     * @param string $path Optional path.
     *
     * @return string
     */
    public function home_url( string $path = '' ): string;

    /**
     * Admin URL.
     *
     * @param string $path Optional path.
     *
     * @return string
     */
    public function admin_url( string $path = '' ): string;

    /**
     * Validate a redirect target.
     *
     * @param string $url      Target.
     * @param string $fallback Fallback when invalid.
     *
     * @return string
     */
    public function validate_redirect( string $url, string $fallback ): string;

    /**
     * Login URL.
     *
     * @return string
     */
    public function login_url(): string;

    /**
     * Sanitize a URL for storage or redirect use.
     *
     * @param string $url URL.
     *
     * @return string
     */
    public function sanitize_url( string $url ): string;

    /**
     * Escape a URL for output.
     *
     * @param string $url URL.
     *
     * @return string
     */
    public function escape_url( string $url ): string;
}
