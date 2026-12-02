<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface as Canonical_Charge_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface instead.
 */
if ( ! interface_exists( Charge_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Charge_Repository_Interface::class, Charge_Repository_Interface::class );
}
