<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface as Canonical_Competition_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface instead.
 */
if ( ! interface_exists( Competition_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Competition_Repository_Interface::class, Competition_Repository_Interface::class );
}
