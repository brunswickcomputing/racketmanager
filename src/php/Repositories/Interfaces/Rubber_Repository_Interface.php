<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface as Canonical_Rubber_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface instead.
 */
if ( ! interface_exists( Rubber_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Rubber_Repository_Interface::class, Rubber_Repository_Interface::class );
}
