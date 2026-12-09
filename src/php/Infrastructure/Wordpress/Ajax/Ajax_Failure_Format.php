<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

/**
 * Supported failure response formats for AJAX security verification failures.
 */
enum Ajax_Failure_Format: string {
    case JSON  = 'json';
    case MODAL = 'modal';
}
