<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface as Canonical_Fixture_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface instead.
 */
if ( ! interface_exists( Fixture_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Fixture_Repository_Interface::class, Fixture_Repository_Interface::class );
}
