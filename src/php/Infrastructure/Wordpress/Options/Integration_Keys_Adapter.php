<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Options;

use Racketmanager\Application\Ports\Integration_Keys_Interface;
use Racketmanager\Application\Settings\Integration_Keys;

/**
 * Integration Keys Adapter.
 */
final readonly class Integration_Keys_Adapter implements Integration_Keys_Interface {
    /**
     * Constructor.
     *
     * @param Racketmanager_Option_Reader $reader Value.
     */
    public function __construct( private Racketmanager_Option_Reader $reader ) {
    }

    /**
     * Keys.
     *
     * @return Integration_Keys
     */
    public function keys(): Integration_Keys {
        $s = $this->reader->section( 'keys' );
        return new Integration_Keys(
            Racketmanager_Option_Reader::str( $s, 'googleMapsKey' ),
            Racketmanager_Option_Reader::str( $s, 'recaptchaSiteKey' ),
            Racketmanager_Option_Reader::str( $s, 'recaptchaSecretKey' )
        );
    }
}
