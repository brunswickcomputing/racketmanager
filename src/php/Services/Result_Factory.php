<?php
declare( strict_types=1 );

namespace Racketmanager\Services;

use Racketmanager\Domain\Result\Result_Factory as Domain_Result_Factory;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Result\Result_Factory instead.
 */
if ( ! class_exists( Result_Factory::class, false ) ) {
    class_alias( Domain_Result_Factory::class, Result_Factory::class );
}
