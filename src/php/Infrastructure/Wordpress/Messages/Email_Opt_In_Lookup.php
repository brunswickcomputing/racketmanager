<?php
declare( strict_types=1 );

/**
 * Email opt-in choice lookup.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Infrastructure\Wordpress\Messages;

/**
 * Provides lookup tables for user email opt-in preferences.
 */
final class Email_Opt_In_Lookup {
    /**
     * Get email opt in choices.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return [
            '1' => __( 'Tournament notification', 'racketmanager' ),
        ];
    }

    /**
     * Get email opt in text.
     *
     * @param string $opt_in Opt-in key.
     * @return string Label or 'Unknown'.
     */
    public static function label( string $opt_in ): string {
        $all = self::all();
        return empty( $all[ $opt_in ] ) ? __( 'Unknown', 'racketmanager' ) : $all[ $opt_in ];
    }
}
