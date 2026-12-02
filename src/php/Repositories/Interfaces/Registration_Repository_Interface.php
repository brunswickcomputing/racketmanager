<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Club\Ports\Registration_Repository_Interface as Canonical_Registration_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Club\Ports\Registration_Repository_Interface instead.
 */
if ( ! interface_exists( Registration_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Registration_Repository_Interface::class, Registration_Repository_Interface::class );
}
