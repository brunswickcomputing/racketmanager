<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Account\Commands;

/**
 * Command for deleting messages by type via AJAX.
 */
readonly class Delete_Messages_Command {
    public function __construct(
        public ?string $message_type,
        public int $user_id
    ) {
    }
}
