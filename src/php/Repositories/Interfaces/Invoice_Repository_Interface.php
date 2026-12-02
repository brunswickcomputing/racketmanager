<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface as Canonical_Invoice_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface instead.
 */
if ( ! interface_exists( Invoice_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Invoice_Repository_Interface::class, Invoice_Repository_Interface::class );
}
