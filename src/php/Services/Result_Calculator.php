<?php
declare( strict_types=1 );

namespace Racketmanager\Services;

use Racketmanager\Domain\Scoring\Services\Result_Calculator as Domain_Result_Calculator;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Scoring\Services\Result_Calculator instead.
 */
if ( ! class_exists( Result_Calculator::class, false ) ) {
    class_alias( Domain_Result_Calculator::class, Result_Calculator::class );
}
