<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Locale;

use Racketmanager\Application\Ports\Locale_Currency_Interface;
use Racketmanager\Domain\Shared\Currency_Code;

/**
 * Applies the WordPress locale and tracks the resulting currency code.
 */
final class Locale_Adapter implements Locale_Currency_Interface {
    private string $currency_code = 'GBP';

    /**
     * Set the locale info.
     */
    public function racketmanager_locale(): void {
        $locale = get_locale();
        setlocale( LC_ALL, $locale );
        $locale_info = localeconv();

        $this->currency_code = Currency_Code::resolve( $locale_info['int_curr_symbol'], $locale );
    }

    /**
     * Currency code resolved from the locale.
     */
    public function currency_code(): string {
        return $this->currency_code;
    }
}
