<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

/**
 * Capability constants used in AJAX action security policies.
 */
final class Ajax_Capability {
    public const string LOGGED_IN = 'read';
    public const string PUBLIC    = '__public__';
}
