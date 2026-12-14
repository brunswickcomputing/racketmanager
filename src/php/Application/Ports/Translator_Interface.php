<?php
declare( strict_types=1 );

/**
 * Translator port.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Ports;

/**
 * Translates user-facing text.
 */
interface Translator_Interface {
    /**
     * Translate a string.
     *
     * @param string $text Text to translate.
     *
     * @return string
     */
    public function translate( string $text ): string;
}
