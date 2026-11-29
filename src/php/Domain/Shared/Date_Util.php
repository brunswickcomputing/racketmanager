<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Shared;

/**
 * Domain utility for date adjustments.
 *
 * @package RacketManager
 * @subpackage Domain\Shared
 */
class Date_Util {

    /**
     * Amend date function.
     *
     * @param string $date Date string.
     * @param int    $adjustment_value Adjustment amount.
     * @param string $adjustment_type Adjustment type ('+' or '-'), default '+'.
     * @param string $adjustment_period Adjustment period ('day', 'week', 'month', 'year', etc.), default 'day'.
     * @return string New formatted date string.
     */
    public static function amend_date( string $date, int $adjustment_value, string $adjustment_type = '+', string $adjustment_period = 'day' ): string {
        if ( $date && $adjustment_value ) {
            $format = str_contains( $date, ':' ) ? 'Y-m-d H:i:s' : 'Y-m-d';
            return gmdate( $format, strtotime( $date . ' ' . $adjustment_type . $adjustment_value . $adjustment_period ) );
        }

        return $date;
    }
}
