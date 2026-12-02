<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Export\DTO;

use Racketmanager\Domain\DTO\Export\Export_Criteria as Canonical_Export_Criteria;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\DTO\Export\Export_Criteria instead.
 */
if ( ! class_exists( Export_Criteria::class, false ) ) {
    class_alias( Canonical_Export_Criteria::class, Export_Criteria::class );
}
