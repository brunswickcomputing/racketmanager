<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Season\Ports\Season_Repository_Interface as Canonical_Season_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Season\Ports\Season_Repository_Interface instead.
 */
if ( ! interface_exists( Season_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Season_Repository_Interface::class, Season_Repository_Interface::class );
}
