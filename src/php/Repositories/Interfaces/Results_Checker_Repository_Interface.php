<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface as Canonical_Results_Checker_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface instead.
 */
if ( ! interface_exists( Results_Checker_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Results_Checker_Repository_Interface::class, Results_Checker_Repository_Interface::class );
}
