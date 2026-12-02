<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Communication\Ports\Results_Report_Repository_Interface as Canonical_Results_Report_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Communication\Ports\Results_Report_Repository_Interface instead.
 */
if ( ! interface_exists( Results_Report_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Results_Report_Repository_Interface::class, Results_Report_Repository_Interface::class );
}
