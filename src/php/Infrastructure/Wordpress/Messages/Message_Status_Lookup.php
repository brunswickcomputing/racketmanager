<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use function __;

/**
 * Application lookup for message statuses.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Message_Status_Lookup {

    /**
     * Get all message statuses with localized labels.
     *
     * @return array<int, string>
     */
    public static function all(): array {
        return [
            0 => __( 'read', 'racketmanager' ),
            1 => __( 'unread', 'racketmanager' ),
        ];
    }

    /**
     * Get localized message status label.
     *
     * @param int|string|null $status Status key.
     * @return string
     */
    public static function label( int|string|null $status ): string {
        return match ( (int) $status ) {
            0       => __( 'read', 'racketmanager' ),
            1       => __( 'unread', 'racketmanager' ),
            default => __( 'Unknown', 'racketmanager' ),
        };
    }
}
