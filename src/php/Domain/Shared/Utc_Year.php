<?php
declare( strict_types=1 );
/**
 * Utc_Year helper
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Domain/Shared
 */

namespace Racketmanager\Domain\Shared;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Derives the UTC calendar year from a point in time.
 */
final class Utc_Year {
    /**
     * Get the UTC year of a moment.
     *
     * @param DateTimeImmutable $moment Moment in any timezone.
     * @return int
     */
    public static function of( DateTimeImmutable $moment ): int {
        return (int) $moment->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y' );
    }
}
