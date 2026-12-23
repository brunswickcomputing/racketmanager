<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Settings;

/**
 * Third-party integration keys.
 */
final readonly class Integration_Keys {
    /**
     * Constructor.
     *
     * @param string $google_maps_key Value.
     * @param string $recaptcha_site_key Value.
     * @param string $recaptcha_secret_key Value.
     */
    public function __construct(
        public string $google_maps_key = '',
        public string $recaptcha_site_key = '',
        public string $recaptcha_secret_key = ''
    ) {
    }
}
