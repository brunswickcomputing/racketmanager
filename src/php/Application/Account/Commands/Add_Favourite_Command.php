<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Account\Commands;

/**
 * Command for adding or removing a favourite item via AJAX.
 */
readonly class Add_Favourite_Command {
    public function __construct(
        public string $type,
        public int $id,
        public int $user_id
    ) {
    }
}
