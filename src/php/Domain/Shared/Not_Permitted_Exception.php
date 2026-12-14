<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Shared;

use RuntimeException;

/**
 * Thrown when the actor may not perform the requested operation (replaces a permission WP_Error).
 */
class Not_Permitted_Exception extends RuntimeException {

    /**
     * Constructor.
     *
     * @param string $message Message shown to the user.
     * @param string $field Field/code the message is attached to (e.g. 'club').
     */
    public function __construct( string $message, public readonly string $field = '' ) {
        parent::__construct( $message );
    }
}
