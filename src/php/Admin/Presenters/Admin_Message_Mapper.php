<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Presenters;

use Racketmanager\Application\Admin\DTO\Admin_Message_Type;

/**
 * Maps admin message types to legacy bridge severity values.
 *
 * The legacy bridge represents severities as mixed boolean and string values, where
 * errors use true, warnings and informational messages use strings, and success
 * falls back to false.
 */
final class Admin_Message_Mapper {

    /**
     * Converts an admin message type to its legacy representation.
     *
     * @param Admin_Message_Type|null $type The admin message type to convert.
     *
     * @return bool|string The legacy value for the message type.
     */
    public static function to_legacy( ?Admin_Message_Type $type ): bool|string {
        return match ( $type ) {
            Admin_Message_Type::ERROR   => true,
            Admin_Message_Type::WARNING => 'warning',
            Admin_Message_Type::INFO    => 'info',
            Admin_Message_Type::SUCCESS => false,
            default => false,
        };
    }
}
