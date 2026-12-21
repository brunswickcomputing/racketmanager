<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Shared;

/**
 * Resolves an ISO currency code from a locale's international currency symbol.
 */
final readonly class Currency_Code {
    private const DEFAULT_CODE = 'GBP';

    /**
     * Resolve the currency code, falling back to GBP when the locale provides none.
     *
     * @param string $int_curr_symbol Symbol from localeconv().
     * @param string $locale          WordPress locale, e.g. en_GB.
     */
    public static function resolve( string $int_curr_symbol, string $locale ): string {
        $currency = trim( $int_curr_symbol );
        if ( '' === $currency || str_contains( $currency, '¤' ) ) {
            return self::DEFAULT_CODE;
        }
        if ( 'EUR' === $currency && 'en_GB' === $locale ) {
            return self::DEFAULT_CODE;
        }

        return $currency;
    }
}
