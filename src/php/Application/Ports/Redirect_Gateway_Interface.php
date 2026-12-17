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
}
