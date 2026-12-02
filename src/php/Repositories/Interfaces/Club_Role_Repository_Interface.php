<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface as Canonical_Club_Role_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface instead.
 */
if ( ! interface_exists( Club_Role_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Club_Role_Repository_Interface::class, Club_Role_Repository_Interface::class );
}
