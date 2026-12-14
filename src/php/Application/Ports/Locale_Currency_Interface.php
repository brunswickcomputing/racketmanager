<?php
/**
 * Locale currency port
 *
 * @package RacketManager
 * @subpackage Application/Ports
 */

declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

/**
 * Provides the currency code resolved from the active locale.
 */
interface Locale_Currency_Interface {
    /**
     * Currency code resolved from the locale.
     */
    public function currency_code(): string;
}
