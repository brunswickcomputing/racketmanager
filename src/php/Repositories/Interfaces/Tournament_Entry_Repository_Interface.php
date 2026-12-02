<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface as Canonical_Tournament_Entry_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface instead.
 */
if ( ! interface_exists( Tournament_Entry_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Tournament_Entry_Repository_Interface::class, Tournament_Entry_Repository_Interface::class );
}
