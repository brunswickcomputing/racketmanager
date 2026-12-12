<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

/**
 * Port for read access to site identity details and configured contact emails.
 */
interface Site_Info_Interface {
    /**
     * Get the site name.
     */
    public function get_site_name(): string;

    /**
     * Get the site URL.
     */
    public function get_site_url(): string;

    /**
     * Get the site administrator email.
     */
    public function get_admin_email(): string;

    /**
     * Get the confirmation email configured for a competition type.
     *
     * @param string $type Competition type.
     */
    public function get_confirmation_email( string $type ): string;
}
