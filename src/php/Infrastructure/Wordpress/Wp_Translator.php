<?php
declare( strict_types=1 );

/**
 * WordPress translator adapter.
 *
 * @package RacketManager
 * @subpackage Infrastructure
 */

namespace Racketmanager\Infrastructure\Wordpress;

use Racketmanager\Application\Ports\Translator_Interface;

/**
 * Translates via WordPress gettext.
 */
final class Wp_Translator implements Translator_Interface {
    /**
     * Translate a string.
     *
     * @param string $text Text to translate.
     *
     * @return string
     */
    public function translate( string $text ): string {
        return __( $text, 'racketmanager' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
    }
}
