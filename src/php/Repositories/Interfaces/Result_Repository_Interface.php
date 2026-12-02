<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Result\Ports\Result_Repository_Interface as Canonical_Result_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Result\Ports\Result_Repository_Interface instead.
 */
if ( ! interface_exists( Result_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Result_Repository_Interface::class, Result_Repository_Interface::class );
}
