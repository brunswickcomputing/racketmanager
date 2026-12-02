<?php
declare( strict_types=1 );

namespace Racketmanager\Repositories\Interfaces;

use Racketmanager\Domain\Player\Ports\Player_Statistics_Repository_Interface as Canonical_Player_Statistics_Repository_Interface;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Player\Ports\Player_Statistics_Repository_Interface instead.
 */
if ( ! interface_exists( Player_Statistics_Repository_Interface::class, false ) ) {
    class_alias( Canonical_Player_Statistics_Repository_Interface::class, Player_Statistics_Repository_Interface::class );
}
