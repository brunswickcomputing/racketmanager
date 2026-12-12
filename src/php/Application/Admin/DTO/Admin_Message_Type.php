<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\DTO;

/**
 * Defines the available admin message types for status and feedback notifications.
 */
enum Admin_Message_Type: string {
    case SUCCESS = 'success';
    case WARNING = 'warning';
    case ERROR   = 'error';
    case INFO    = 'info';
}
