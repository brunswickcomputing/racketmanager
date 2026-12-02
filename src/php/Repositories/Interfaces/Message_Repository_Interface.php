<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Communication\Ports\Message_Repository_Interface as Canonical_Message_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Communication\Ports\Message_Repository_Interface instead.
 */
if ( ! interface_exists( Message_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Message_Repository_Interface::class, Message_Repository_Interface::class );
}
