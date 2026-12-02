<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Ports\Repository_Interface as Canonical_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Ports\Repository_Interface instead.
 */
if ( ! interface_exists( Repository_Interface::class, false ) ) {
    class_alias( Canonical_Repository_Interface::class, Repository_Interface::class );
}
