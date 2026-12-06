<?php
/**
 * Currency Formatter
 *
 * @package RacketManager
 * @subpackage Presentation/Formatters
 */

declare( strict_types=1 );

namespace Racketmanager\Presentation\Formatters;

use NumberFormatter;

/**
 * Currency formatting for presentation templates, view models, and views.
 */
final readonly class Currency_Formatter {

    /**
     * Get the NumberFormatter for the current WordPress locale.
     *
     * @return NumberFormatter|null Currency formatter, or null when unavailable.
     */
    public static function get_currency_format(): ?NumberFormatter {
        $locale    = function_exists( 'get_locale' ) ? get_locale() : 'en_GB';
        $formatter = numfmt_create( $locale, NumberFormatter::CURRENCY );

        return false === $formatter ? null : $formatter;
    }

    /**
     * Get the ISO currency code for the current WordPress locale.
     *
     * @return string Currency code (GBP when the locale provides none).
     */
    public static function get_currency_code(): string {
        $locale = function_exists( 'get_locale' ) ? get_locale() : 'en_GB';
        setlocale( LC_ALL, $locale );
        $locale_info = localeconv();

        return ( empty( $locale_info['int_curr_symbol'] ) || 'EUR' === trim( $locale_info['int_curr_symbol'] ) && 'en_GB' === $locale ) ? 'GBP' : ( ( empty( $locale_info['int_curr_symbol'] ) || false !== strpos( $locale_info['int_curr_symbol'], '¤' ) ) ? 'GBP' : trim( $locale_info['int_curr_symbol'] ) );
    }

    /**
     * Format a currency amount according to locale and currency code.
     *
     * @param string|float|int|null $amount        Amount to format.
     * @param string|null           $currency_code Optional ISO currency code override.
     * @param string|null           $locale        Optional locale string override.
     * @return string Formatted currency string.
     */
    public static function format_currency( string|float|int|null $amount, ?string $currency_code = null, ?string $locale = null ): string {
        $numeric_amount = ( null === $amount || '' === (string) $amount || ! is_numeric( (string) $amount ) ) ? 0.0 : (float) $amount;
        $loc            = $locale ?? ( function_exists( 'get_locale' ) ? get_locale() : 'en_GB' );
        $code           = $currency_code ?? self::get_currency_code();

        if ( null !== $locale && '' !== $locale ) {
            $formatter = numfmt_create( $locale, NumberFormatter::CURRENCY );
            if ( false !== $formatter && null !== $formatter ) {
                $formatted = numfmt_format_currency( $formatter, $numeric_amount, $code );
                if ( false !== $formatted ) {
                    return $formatted;
                }
            }
        } else {
            $formatter = self::get_currency_format();
            if ( null !== $formatter ) {
                $formatted = numfmt_format_currency( $formatter, $numeric_amount, $code );
                if ( false !== $formatted ) {
                    return $formatted;
                }
            }
        }

        $fallback_formatter = numfmt_create( $loc, NumberFormatter::CURRENCY );
        if ( false !== $fallback_formatter && null !== $fallback_formatter ) {
            $formatted = numfmt_format_currency( $fallback_formatter, $numeric_amount, $code );
            if ( false !== $formatted ) {
                return $formatted;
            }
        }

        return $code . ' ' . number_format( $numeric_amount, 2 );
    }
}
