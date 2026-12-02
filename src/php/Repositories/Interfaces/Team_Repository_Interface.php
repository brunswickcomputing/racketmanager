<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Team\Ports\Team_Repository_Interface as Canonical_Team_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Team\Ports\Team_Repository_Interface instead.
 */
if ( ! interface_exists( Team_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Team_Repository_Interface::class, Team_Repository_Interface::class );
}
