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

    /**
     * Format a date string using standard gmdate (non-localized domain formatting).
     *
     * Note: This is a pure PHP domain formatter that produces canonical English representations
     * (e.g. '15 May 2026'). For localized presentation formatted via WordPress mysql2date / date_i18n,
     * use Admin_Date_Presenter::format_date instead.
     *
     * @param string|null   $date Date string.
     * @param string        $format Date format, default 'j M Y'.
     * @param callable|null $translator Optional translator callback (e.g. '__') for fallback label.
     * @return string Formatted date string, or 'N/A' when empty or invalid.
     */
    public static function format_date( ?string $date, string $format = 'j M Y', ?callable $translator = null ): string {
        $na = null !== $translator ? (string) $translator( 'N/A', 'racketmanager' ) : 'N/A';

        if ( null === $date || '' === trim( $date ) || '0000-00-00' === $date || '0000-00-00 00:00:00' === $date ) {
            return $na;
        }

        $timestamp = strtotime( $date );
        if ( false === $timestamp ) {
            return $na;
        }

        return gmdate( $format, $timestamp );
    }
}
