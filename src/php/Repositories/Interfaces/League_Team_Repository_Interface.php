<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface as Canonical_League_Team_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface instead.
 */
if ( ! interface_exists( League_Team_Repository_Interface::class, false ) ) {
    class_alias( Canonical_League_Team_Repository_Interface::class, League_Team_Repository_Interface::class );
}
